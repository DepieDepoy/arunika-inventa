<?php

namespace App\Http\Controllers\Api\V1\Asset;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\ApprovalController;
use App\Models\ApprovalStep;
use App\Models\AssetRequest;
use App\Services\Approval\ApprovalChain;
use App\Services\Asset\AssetRequestService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Permintaan Aset untuk aplikasi mobile (aturan = web, lewat AssetRequestService).
 *
 *  - pengaju (asset.request)          : permintaannya sendiri
 *  - penyetuju / pencatat aset        : semua permintaan di cabang yang bisa diaksesnya
 *  Persetujuan approval berjenjang lewat /approvals; approval biasa (tanpa rantai)
 *  bisa lewat /asset-requests/{id}/approve|reject.
 */
class AssetRequestController extends ApiController
{
    public function __construct(
        protected AssetRequestService $service,
        protected ApprovalChain $chain
    ) {
    }

    /** GET /asset-requests?status=&search= */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));

        [, $from, $to] = AssetRequest::periodRange($request->query('period'), $request->query('from'), $request->query('to'));

        $requests = $this->visible($request)
            ->inPeriod($from, $to)
            ->when(array_key_exists($status, AssetRequest::STATUSES), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('item_name', 'like', "%{$search}%")->orWhere('request_no', 'like', "%{$search}%")))
            ->with(['requester:id,name,job_title', 'category:id,category_name', 'branch:id,branch_name'])
            ->orderByRaw("FIELD(status, 'pending', 'approved') DESC")
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->paginated('requests', $requests, fn (AssetRequest $r) => $this->present($r, $user));
    }

    /** GET /asset-requests/{id} */
    public function show(Request $request, int $id): JsonResponse
    {
        $model = $this->find($request, $id);
        $model->load(['requester:id,name,job_title', 'category:id,category_name', 'branch:id,branch_name']);

        return $this->ok(['request' => $this->present($model, $request->user(), withChain: true)]);
    }

    /** POST /asset-requests (multipart bila ada document) */
    public function store(Request $request): JsonResponse
    {
        $companyId = (int) $request->user()->company_id;
        $data = $request->validate([
            'item_name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('company_id', $companyId)],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'estimated_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'branch_id' => ['nullable', 'integer'],
            'location' => ['nullable', 'string', 'max:255'],
            'for_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $companyId)],
            'needed_by' => ['required', 'date', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'item_name.required' => __('Nama barang wajib diisi.'),
            'needed_by.required' => __('Tanggal dibutuhkan wajib diisi.'),
            'needed_by.after_or_equal' => __('Tanggal dibutuhkan tidak boleh sebelum hari ini.'),
            'reason.required' => __('Alasan / kebutuhan wajib diisi.'),
            'reason.min' => __('Alasan / kebutuhan minimal 10 karakter.'),
        ]);

        try {
            $model = $this->service->create($request->user(), $data, $request->file('document'));
        } catch (ValidationException $e) {
            return $this->fail(collect($e->errors())->flatten()->first(), 'VALIDATION_ERROR', 422, $e->errors());
        }

        $model->load(['requester:id,name,job_title', 'category:id,category_name', 'branch:id,branch_name']);

        return $this->ok(
            ['request' => $this->present($model, $request->user(), withChain: true)],
            __('Permintaan :p1 terkirim dan menunggu persetujuan.', ['p1' => $model->request_no]),
            201
        );
    }

    /** POST /asset-requests/{id}/approve — approval biasa / tahap milik user */
    public function approve(Request $request, int $id): JsonResponse
    {
        $this->find($request, $id);

        return app(ApprovalController::class)->approve($request, 'asset_request', $id);
    }

    /** POST /asset-requests/{id}/reject */
    public function reject(Request $request, int $id): JsonResponse
    {
        $this->find($request, $id);

        return app(ApprovalController::class)->reject($request, 'asset_request', $id);
    }

    /** POST /asset-requests/{id}/withdraw — hanya pengaju, selama masih menunggu */
    public function withdraw(Request $request, int $id): JsonResponse
    {
        $model = $this->find($request, $id);

        try {
            $this->service->withdraw($model, $request->user());
        } catch (ValidationException $e) {
            return $this->fail(collect($e->errors())->flatten()->first(), 'INVALID_STATUS', 422, $e->errors());
        }

        return $this->ok(['status' => AssetRequest::STATUS_WITHDRAWN], __('Permintaan :p1 ditarik.', ['p1' => $model->request_no]));
    }

    protected function visible(Request $request)
    {
        $user = $request->user();
        $seesAll = $user->hasPermission('asset.request_approve') || $user->hasPermission('asset.create');
        $branches = BranchAccess::accessibleBranchIds($user);

        return AssetRequest::query()->where('company_id', $user->company_id)
            ->when(!$seesAll, fn ($q) => $q->where('requested_by', $user->id))
            ->when($seesAll && $branches !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('branch_id', $branches)->orWhere('requested_by', $user->id)));
    }

    protected function find(Request $request, int $id): AssetRequest
    {
        $user = $request->user();
        $model = $this->visible($request)->find($id);

        if ($model) {
            return $model;
        }

        // Penyetuju yang ditunjuk rantai atasan boleh membuka walau di cabang lain.
        $assigned = ApprovalStep::query()
            ->where('company_id', $user->company_id)
            ->where('approvable_type', (new AssetRequest())->getMorphClass())
            ->where('approvable_id', $id)
            ->where('approver_id', $user->id)
            ->exists();
        abort_unless($assigned, 404);

        return AssetRequest::query()->where('company_id', $user->company_id)->findOrFail($id);
    }

    protected function present(AssetRequest $r, $user, bool $withChain = false): array
    {
        $data = ApprovalController::presentAssetRequest($r);
        $current = $r->isPending() ? $this->chain->current($r) : null;
        $hasChain = $this->chain->hasSteps($r);

        $data['can_withdraw'] = $r->isPending() && (int) $r->requested_by === (int) $user->id;
        $data['can_decide'] = $r->isPending() && (int) $r->requested_by !== (int) $user->id && ($hasChain
            ? $current && (int) $current->approver_id === (int) $user->id
            : $this->service->canApproveRegular($user, $r));
        $data['current_approver'] = $current?->approver?->name;

        if ($withChain) {
            $data['chain'] = $this->chain->steps($r)->map(fn ($s) => [
                'step_no' => (int) $s->step_no,
                'approver' => $s->approver?->name,
                'status' => $s->status,
                'decided_at' => $this->dateTime($s->decided_at),
                'note' => $s->note,
            ])->values();
        }

        return $data;
    }
}
