<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ApprovalStep;
use App\Models\Asset;
use App\Models\AssetDisposalRequest;
use App\Models\AssetRequest;
use App\Services\Approval\ApprovalChain;
use App\Services\Asset\AssetLifecycleService;
use App\Services\Asset\AssetRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * "Persetujuan Saya" untuk aplikasi mobile: tahap approval berjenjang yang ditujukan
 * ke user login (penghapusan aset & permintaan aset). Aturan bisnis = web.
 */
class ApprovalController extends ApiController
{
    public const KINDS = ['disposal', 'asset_request'];

    public function __construct(
        protected ApprovalChain $chain,
        protected AssetLifecycleService $lifecycle,
        protected AssetRequestService $assetRequests
    ) {
    }

    /** GET /approvals?tab=pending|history */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tab = $request->query('tab') === 'history' ? 'history' : 'pending';

        $steps = ApprovalStep::query()
            ->where('company_id', $user->company_id)
            ->where('approver_id', $user->id)
            ->when($tab === 'pending',
                fn ($q) => $q->where('status', ApprovalStep::PENDING)->orderBy('created_at'),
                fn ($q) => $q->whereIn('status', [ApprovalStep::APPROVED, ApprovalStep::REJECTED])->latest('decided_at'))
            ->paginate($this->perPage($request));

        $disposalType = (new AssetDisposalRequest())->getMorphClass();
        $assetRequestType = (new AssetRequest())->getMorphClass();

        $disposals = AssetDisposalRequest::query()->withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->whereIn('id', collect($steps->items())->where('approvable_type', $disposalType)->pluck('approvable_id'))
            ->with('requester:id,name,job_title')
            ->get()->keyBy('id');
        $assets = Asset::query()->withoutGlobalScopes()->withTrashed()
            ->whereIn('id', $disposals->pluck('asset_id'))
            ->get(['id', 'asset_code', 'asset_name', 'location', 'purchase_price'])->keyBy('id');
        $assetRequests = AssetRequest::query()
            ->where('company_id', $user->company_id)
            ->whereIn('id', collect($steps->items())->where('approvable_type', $assetRequestType)->pluck('approvable_id'))
            ->with(['requester:id,name,job_title', 'category:id,category_name', 'branch:id,branch_name'])
            ->get()->keyBy('id');

        $chains = ApprovalStep::query()
            ->whereIn('approvable_type', [$disposalType, $assetRequestType])
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('approvable_type', $disposalType)->whereIn('approvable_id', $disposals->keys()))
                ->orWhere(fn ($w) => $w->where('approvable_type', $assetRequestType)->whereIn('approvable_id', $assetRequests->keys())))
            ->with('approver:id,name')
            ->orderBy('step_no')
            ->get()
            ->groupBy(fn ($s) => $s->approvable_type . ':' . $s->approvable_id);

        $response = $this->paginated('approvals', $steps, function (ApprovalStep $step) use ($disposalType, $disposals, $assets, $assetRequests, $chains) {
            $isDisposal = $step->approvable_type === $disposalType;
            $chain = $chains[$step->approvable_type . ':' . $step->approvable_id] ?? collect();

            return [
                'step_id' => $step->id,
                'kind' => $isDisposal ? 'disposal' : 'asset_request',
                'kind_label' => $isDisposal ? __('Penghapusan aset') : __('Permintaan aset'),
                'request_id' => (int) $step->approvable_id,
                'step_no' => (int) $step->step_no,
                'total_steps' => $chain->count(),
                'is_last_step' => !$chain->contains(fn ($s) => $s->status === ApprovalStep::WAITING),
                'status' => $step->status,
                'note' => $step->note,
                'decided_at' => $this->dateTime($step->decided_at),
                'created_at' => $this->dateTime($step->created_at),
                'request' => $isDisposal
                    ? $this->presentDisposal($disposals[$step->approvable_id] ?? null, $assets)
                    : self::presentAssetRequest($assetRequests[$step->approvable_id] ?? null),
                'chain' => $chain->map(fn ($s) => [
                    'step_no' => (int) $s->step_no,
                    'approver' => $s->approver?->name,
                    'status' => $s->status,
                    'decided_at' => $this->dateTime($s->decided_at),
                    'note' => $s->note,
                ])->values(),
            ];
        });

        $payload = $response->getData(true);
        $payload['data']['pending_count'] = ApprovalStep::query()
            ->where('company_id', $user->company_id)->where('approver_id', $user->id)
            ->where('status', ApprovalStep::PENDING)->count();

        return response()->json($payload);
    }

    /** POST /approvals/{kind}/{id}/approve  body: decision_note (opsional) */
    public function approve(Request $request, string $kind, int $id): JsonResponse
    {
        $note = $request->validate(['decision_note' => ['nullable', 'string', 'max:500']])['decision_note'] ?? null;

        return $this->decide($request, $kind, $id, true, $note);
    }

    /** POST /approvals/{kind}/{id}/reject  body: decision_note (wajib, min 5) */
    public function reject(Request $request, string $kind, int $id): JsonResponse
    {
        $note = (string) $request->validate(
            ['decision_note' => ['required', 'string', 'min:5', 'max:500']],
            ['decision_note.required' => __('Alasan penolakan wajib diisi.'), 'decision_note.min' => __('Alasan penolakan minimal 5 karakter.')]
        )['decision_note'];

        return $this->decide($request, $kind, $id, false, $note);
    }

    protected function decide(Request $request, string $kind, int $id, bool $approve, ?string $note): JsonResponse
    {
        abort_unless(in_array($kind, self::KINDS, true), 404);
        $user = $request->user();

        try {
            if ($kind === 'disposal') {
                $model = AssetDisposalRequest::query()->withoutGlobalScopes()->where('company_id', $user->company_id)->findOrFail($id);
                // Multi-PT / cabang: hanya pengajuan atas aset di cakupan user.
                $this->ensureVisible($user, $model, fn () => $user->hasPermission('asset.dispose_approve')
                    && AssetDisposalRequest::query()->whereKey($model->id)->visibleTo($user)->exists());

                if (!$approve) {
                    $this->lifecycle->rejectDisposalRequest($model, $user, $note);

                    return $this->ok(['status' => 'rejected'], __('Pengajuan :p1 ditolak. Aset tetap aktif.', ['p1' => $model->request_no]));
                }

                $disposal = $this->lifecycle->approveDisposalRequest($model, $user, $note);

                return $disposal
                    ? $this->ok(['status' => 'approved'], __('Pengajuan :p1 disetujui.', ['p1' => $model->request_no]))
                    : $this->ok(['status' => 'forwarded', 'next_approver' => $this->chain->current($model)?->approver?->name],
                        __('Pengajuan :p1 disetujui dan diteruskan ke :p2.', ['p1' => $model->request_no, 'p2' => $this->chain->current($model)?->approver?->name ?? '-']));
            }

            $model = AssetRequest::query()->where('company_id', $user->company_id)->findOrFail($id);
            $this->ensureVisible($user, $model, fn () => $this->assetRequests->canApproveRegular($user, $model));

            if (!$approve) {
                $this->assetRequests->reject($model, $user, $note);

                return $this->ok(['status' => 'rejected'], __('Permintaan :p1 ditolak.', ['p1' => $model->request_no]));
            }

            $result = $this->assetRequests->approve($model, $user, $note);

            return $result->isPending()
                ? $this->ok(['status' => 'forwarded', 'next_approver' => $this->chain->current($result)?->approver?->name],
                    __('Permintaan :p1 disetujui dan diteruskan ke :p2.', ['p1' => $result->request_no, 'p2' => $this->chain->current($result)?->approver?->name ?? '-']))
                : $this->ok(['status' => 'approved'], __('Permintaan :p1 disetujui. Petugas aset bisa mencatatnya setelah barang diterima.', ['p1' => $result->request_no]));
        } catch (ValidationException $e) {
            return $this->fail(collect($e->errors())->flatten()->first(), 'APPROVAL_NOT_ALLOWED', 422, $e->errors());
        }
    }

    /** Hanya penyetuju yang ditunjuk rantai, atau pemegang hak approval biasa. */
    protected function ensureVisible($user, $model, callable $regular): void
    {
        $assigned = ApprovalStep::query()
            ->where('approvable_type', $model->getMorphClass())
            ->where('approvable_id', $model->getKey())
            ->where('approver_id', $user->id)
            ->exists();

        // Pengaju tetap "melihat" pengajuannya agar mendapat pesan yang jelas dari service
        // ("harus diputuskan oleh pengguna lain"), bukan 404.
        $own = (int) $model->requested_by === (int) $user->id;

        abort_unless($assigned || $own || (!$this->chain->hasSteps($model) && $regular()), 404);
    }

    protected function presentDisposal(?AssetDisposalRequest $r, $assets): ?array
    {
        if (!$r) {
            return null;
        }
        $asset = $assets[$r->asset_id] ?? null;

        return [
            'id' => $r->id,
            'request_no' => $r->request_no,
            'type' => $r->disposal_type,
            'type_label' => __($r->typeLabel()),
            'status' => $r->status,
            'status_label' => __($r->statusLabel()),
            'disposal_date' => $this->date($r->disposal_date),
            'proceeds' => (float) $r->proceeds,
            'book_value' => (float) $r->book_value,
            'notes' => $r->notes,
            'document_url' => $r->document_path ? asset('storage/' . $r->document_path) : null,
            'requester' => $r->requester ? ['id' => $r->requester->id, 'name' => $r->requester->name, 'job_title' => $r->requester->job_title] : null,
            'asset' => $asset ? [
                'id' => $asset->id, 'code' => $asset->asset_code, 'name' => $asset->asset_name,
                'location' => $asset->location, 'purchase_price' => (float) $asset->purchase_price,
            ] : null,
        ];
    }

    public static function presentAssetRequest(?AssetRequest $r): ?array
    {
        if (!$r) {
            return null;
        }

        return [
            'id' => $r->id,
            'request_no' => $r->request_no,
            'item_name' => $r->item_name,
            'category' => $r->category?->category_name,
            'category_id' => $r->category_id ? (int) $r->category_id : null,
            'quantity' => (int) $r->quantity,
            'fulfilled_quantity' => (int) $r->fulfilled_quantity,
            'estimated_price' => (float) $r->estimated_price,
            'total_estimate' => $r->totalEstimate(),
            'branch' => $r->branch?->branch_name,
            'location' => $r->location,
            'needed_by' => $r->needed_by?->toDateString(),
            'reason' => $r->reason,
            'document_url' => $r->document_path ? asset('storage/' . $r->document_path) : null,
            'status' => $r->status,
            'status_label' => __($r->statusLabel()),
            'decision_note' => $r->decision_note,
            'decided_at' => $r->decided_at?->toIso8601String(),
            'requester' => $r->requester ? ['id' => $r->requester->id, 'name' => $r->requester->name, 'job_title' => $r->requester->job_title] : null,
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }
}
