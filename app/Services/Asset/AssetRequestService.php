<?php

namespace App\Services\Asset;

use App\Models\Asset;
use App\Models\AssetRequest;
use App\Models\Company;
use App\Models\User;
use App\Notifications\GlobalNotification;
use App\Services\Approval\ApprovalChain;
use App\Services\CompanyStorage;
use App\Support\BranchAccess;
use App\Support\NotificationText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Permintaan aset + aturan pencatatan aset saat "Aset baru wajib diajukan" aktif.
 *
 * Alur: ajukan → disetujui (berjenjang mengikuti atasan bila fitur paket aktif,
 * selain itu oleh pemilik hak asset.request_approve) → dicatat sebagai aset dari
 * form Tambah Aset (asset_request_id) sampai jumlahnya terpenuhi.
 */
class AssetRequestService
{
    public const PROCESS = 'asset_request';

    /** Alasan input langsung (tanpa permintaan) saat approval aset aktif. */
    public const DIRECT_REASONS = [
        'legacy' => 'Aset lama / belum tercatat',
        'audit' => 'Temuan audit / stock opname',
        'grant' => 'Hibah / pemberian',
        'urgent' => 'Pembelian darurat',
        'other' => 'Lainnya',
    ];

    public function __construct(protected ApprovalChain $chain)
    {
    }

    /*
    |--------------------------------------------------------------------------
    | ATURAN PENCATATAN ASET
    |--------------------------------------------------------------------------
    */

    /**
     * Boleh user ini mencatat aset baru sekarang, dan asal-usulnya apa?
     *
     * @return array{allowed: bool, source: ?string, request: ?AssetRequest, needs_reason: bool, message: ?string}
     */
    public function entryPolicy(User $user, float $price, ?int $requestId = null, ?string $reason = null): array
    {
        $company = Company::query()->find($user->company_id);
        $request = $requestId ? $this->openRequest($user, $requestId) : null;

        if ($requestId && !$request) {
            return $this->deny(__('Permintaan aset tidak ditemukan, belum disetujui, atau jumlahnya sudah terpenuhi.'));
        }

        if ($request) {
            return ['allowed' => true, 'source' => 'request', 'request' => $request, 'needs_reason' => false, 'message' => null];
        }

        // Approval aset tidak aktif: perilaku lama, tanpa catatan asal-usul.
        if (!$company?->requiresAssetApproval()) {
            return ['allowed' => true, 'source' => null, 'request' => null, 'needs_reason' => false, 'message' => null];
        }

        $max = $company->asset_direct_max_price;
        if ($max !== null && $price <= (float) $max) {
            return ['allowed' => true, 'source' => 'threshold', 'request' => null, 'needs_reason' => false, 'message' => null];
        }

        if ($user->hasPermission('asset.create_direct')) {
            if (!array_key_exists((string) $reason, self::DIRECT_REASONS)) {
                return ['allowed' => false, 'source' => 'direct', 'request' => null, 'needs_reason' => true,
                    'message' => __('Approval aset aktif. Pilih alasan input langsung, atau ajukan lewat Permintaan Aset.')];
            }

            return ['allowed' => true, 'source' => 'direct', 'request' => null, 'needs_reason' => true, 'message' => null];
        }

        return $this->deny(__('Perusahaan Anda mewajibkan aset baru diajukan dulu. Silakan buat Permintaan Aset.'));
    }

    /** Dipanggil setelah aset tersimpan: tautkan ke permintaan / beri tahu penyetuju bila input langsung. */
    public function recordEntry(Asset $asset, User $by, array $policy): void
    {
        if (($policy['source'] ?? null) === 'request' && $policy['request']) {
            DB::transaction(function () use ($policy) {
                $request = AssetRequest::query()->whereKey($policy['request']->id)->lockForUpdate()->first();
                if (!$request) {
                    return;
                }
                $request->fulfilled_quantity = (int) $request->fulfilled_quantity + 1;
                if ($request->fulfilled_quantity >= (int) $request->quantity) {
                    $request->status = AssetRequest::STATUS_FULFILLED;
                }
                $request->save();
            });

            return;
        }

        if (($policy['source'] ?? null) === 'direct') {
            $this->notifyDirectEntry($asset, $by);
        }
    }

    protected function openRequest(User $user, int $id): ?AssetRequest
    {
        $request = AssetRequest::query()->where('company_id', $user->company_id)->find($id);

        return $request && $request->isOpenForFulfillment() ? $request : null;
    }

    protected function deny(string $message): array
    {
        return ['allowed' => false, 'source' => null, 'request' => null, 'needs_reason' => false, 'message' => $message];
    }

    /*
    |--------------------------------------------------------------------------
    | PENGAJUAN
    |--------------------------------------------------------------------------
    */

    public function create(User $by, array $data, ?UploadedFile $document = null): AssetRequest
    {
        $companyId = (int) $by->company_id;
        $company = Company::query()->findOrFail($companyId);

        $branchId = BranchAccess::find($companyId, $data['branch_id'] ?? null, $by)?->id ?? BranchAccess::defaultBranchId($companyId, $by);

        $resolved = $this->chain->enabledFor($company, self::PROCESS)
            ? $this->chain->resolve($by, $company->approvalSteps(self::PROCESS))
            : [];

        [$documentPath, $documentName] = $this->storeDocument($company, $document);

        try {
            $request = DB::transaction(function () use ($by, $data, $companyId, $branchId, $documentPath, $documentName, $resolved) {
                DB::table('companies')->where('id', $companyId)->lockForUpdate()->value('id');

                $request = AssetRequest::create([
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                    'request_no' => $this->nextRequestNo($companyId),
                    'item_name' => Str::limit(trim($data['item_name']), 250, ''),
                    'category_id' => $data['category_id'] ?? null,
                    'quantity' => (int) $data['quantity'],
                    'estimated_price' => (float) ($data['estimated_price'] ?? 0),
                    'location' => isset($data['location']) ? Str::limit(trim($data['location']), 250, '') : null,
                    'for_user_id' => $data['for_user_id'] ?? null,
                    'needed_by' => $data['needed_by'] ?? null,
                    'reason' => trim($data['reason']),
                    'document_path' => $documentPath,
                    'document_name' => $documentName,
                    'status' => AssetRequest::STATUS_PENDING,
                    'requested_by' => $by->id,
                ]);

                if ($resolved) {
                    $this->chain->start($request, $companyId, $resolved);
                }

                return $request;
            });
        } catch (\Throwable $e) {
            if ($documentPath) {
                @unlink(storage_path('app/public/' . $documentPath));
            }
            throw $e;
        }

        $resolved ? $this->notifyStepApprover($request) : $this->notifyApprovers($request);

        return $request;
    }

    /** @return AssetRequest hasil akhir; status tetap pending bila diteruskan ke tahap berikutnya. */
    public function approve(AssetRequest $request, User $approver, ?string $note = null): AssetRequest
    {
        $forwarded = false;

        $request = DB::transaction(function () use ($request, $approver, $note, &$forwarded) {
            $request = AssetRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->ensureDecidable($request, $approver);

            if ($this->chain->hasSteps($request) && $this->chain->approveCurrent($request, $approver, $note)) {
                $forwarded = true;

                return $request;
            }

            $request->update([
                'status' => AssetRequest::STATUS_APPROVED,
                'decided_by' => $approver->id,
                'decided_at' => now(),
                'decision_note' => $this->cleanNote($note),
            ]);

            return $request;
        });

        if ($forwarded) {
            $this->notifyStepApprover($request);
        } else {
            $this->notifyDecision($request->fresh(), true);
        }

        return $request->fresh();
    }

    public function reject(AssetRequest $request, User $approver, string $note): AssetRequest
    {
        $note = $this->cleanNote($note);
        if ($note === null || mb_strlen($note) < 5) {
            throw ValidationException::withMessages(['decision_note' => __('Alasan penolakan minimal 5 karakter.')]);
        }

        $request = DB::transaction(function () use ($request, $approver, $note) {
            $request = AssetRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->ensureDecidable($request, $approver);

            if ($this->chain->hasSteps($request)) {
                $this->chain->rejectCurrent($request, $approver, $note);
            }

            $request->update(['status' => AssetRequest::STATUS_REJECTED, 'decided_by' => $approver->id, 'decided_at' => now(), 'decision_note' => $note]);

            return $request;
        });

        $this->notifyDecision($request, false);

        return $request;
    }

    public function withdraw(AssetRequest $request, User $by): AssetRequest
    {
        if (!$request->isPending()) {
            throw ValidationException::withMessages(['request' => __('Permintaan ini sudah diputuskan sehingga tidak bisa ditarik.')]);
        }
        if ((int) $request->requested_by !== (int) $by->id) {
            throw ValidationException::withMessages(['request' => __('Hanya pengaju yang bisa menarik permintaan ini.')]);
        }

        DB::transaction(function () use ($request, $by) {
            $request->update(['status' => AssetRequest::STATUS_WITHDRAWN, 'decided_by' => $by->id, 'decided_at' => now()]);
            $this->chain->cancelOpen($request);
        });

        return $request;
    }

    /** Permintaan disetujui tapi tidak jadi dibeli: tutup sisa jumlahnya. */
    public function close(AssetRequest $request, User $by, string $note): AssetRequest
    {
        if (!$request->isOpenForFulfillment()) {
            throw ValidationException::withMessages(['request' => __('Permintaan ini tidak sedang menunggu pencatatan.')]);
        }

        $request->update([
            'status' => AssetRequest::STATUS_FULFILLED,
            'decision_note' => Str::limit(trim(($request->decision_note ? $request->decision_note . ' | ' : '') . __('Ditutup: :p1', ['p1' => trim($note)])), 490, ''),
        ]);

        return $request;
    }

    protected function ensureDecidable(AssetRequest $request, User $approver): void
    {
        if (!$request->isPending()) {
            throw ValidationException::withMessages(['request' => __('Permintaan ini sudah diputuskan sebelumnya.')]);
        }
        if ((int) $request->requested_by === (int) $approver->id) {
            throw ValidationException::withMessages(['request' => __('Permintaan Anda sendiri harus diputuskan oleh pengguna lain.')]);
        }
        if (!$this->chain->hasSteps($request) && !$this->canApproveRegular($approver, $request)) {
            throw ValidationException::withMessages(['request' => __('Anda tidak memiliki hak untuk menyetujui permintaan ini.')]);
        }
    }

    public function canApproveRegular(User $user, AssetRequest $request): bool
    {
        if (!$user->hasPermission('asset.request_approve')) {
            return false;
        }
        $branches = BranchAccess::accessibleBranchIds($user);

        return $branches === null || in_array((int) $request->branch_id, $branches, true);
    }

    /** Penyetuju approval biasa (tanpa rantai atasan). */
    public function approversFor(AssetRequest $request, ?int $exceptUserId = null): Collection
    {
        return User::query()
            ->where('company_id', $request->company_id)
            ->where('status', 1)
            ->when($exceptUserId, fn ($q) => $q->where('id', '!=', $exceptUserId))
            ->whereHas('role', fn ($r) => $r->where('status', 1)->where(fn ($w) => $w
                ->where('role_code', 'administrator')
                ->orWhereHas('permissions', fn ($p) => $p->where('permission_code', 'asset.request_approve'))))
            ->get()
            ->filter(fn (User $u) => $this->canApproveRegular($u, $request))
            ->values();
    }

    protected function nextRequestNo(int $companyId): string
    {
        $prefix = 'PA-' . now()->format('Ym') . '-';
        $last = AssetRequest::query()->where('company_id', $companyId)->where('request_no', 'like', $prefix . '%')->orderByDesc('request_no')->value('request_no');

        return $prefix . str_pad((string) (($last ? (int) substr($last, strlen($prefix)) : 0) + 1), 4, '0', STR_PAD_LEFT);
    }

    protected function cleanNote(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : Str::limit($note, 490, '');
    }

    /** @return array{0: ?string, 1: ?string} */
    protected function storeDocument(Company $company, ?UploadedFile $file): array
    {
        if (!$file) {
            return [null, null];
        }

        $check = CompanyStorage::checkUpload((int) $company->id, [$file]);
        if (!$check['allowed']) {
            throw ValidationException::withMessages(['document' => $check['message']]);
        }

        $folder = 'documents/' . ($company->company_code ?: 'company-' . $company->id) . '/asset-requests/' . now()->format('Y/m');
        $name = Str::uuid() . '.' . strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $target = storage_path('app/public/' . $folder);
        if (!is_dir($target)) {
            mkdir($target, 0755, true);
        }
        $file->move($target, $name);

        return [$folder . '/' . $name, Str::limit($file->getClientOriginalName(), 250, '')];
    }

    /*
    |--------------------------------------------------------------------------
    | NOTIFIKASI
    |--------------------------------------------------------------------------
    */

    protected function params(AssetRequest $request): array
    {
        return [
            'no' => $request->request_no,
            'item' => $request->item_name,
            'qty' => $request->quantity,
            'by' => $request->requester?->name ?? '-',
        ];
    }

    protected function notifyStepApprover(AssetRequest $request): void
    {
        try {
            $user = $this->chain->current($request)?->approver;
            if ($user) {
                $user->notify($this->newRequestNotification($request, route('approvals.index', [], false)));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected function notifyApprovers(AssetRequest $request): void
    {
        try {
            foreach ($this->approversFor($request, (int) $request->requested_by) as $user) {
                $user->notify($this->newRequestNotification($request, route('asset-requests.index', [], false)));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected function newRequestNotification(AssetRequest $request, string $url): GlobalNotification
    {
        $p = $this->params($request);

        return new GlobalNotification(
            type: 'asset_request',
            title: NotificationText::make('Permintaan aset :no', $p),
            message: NotificationText::make(':by meminta :qty × :item. Mohon disetujui atau ditolak.', $p),
            url: $url,
            extra: ['request_id' => $request->id],
        );
    }

    protected function notifyDecision(AssetRequest $request, bool $approved): void
    {
        try {
            $p = $this->params($request) + ['decider' => $request->decider?->name ?? '-', 'note' => $request->decision_note ?? '-'];
            $url = route('asset-requests.index', [], false);

            $requester = $request->requester;
            if ($requester && (int) $requester->id !== (int) $request->decided_by) {
                $requester->notify(new GlobalNotification(
                    type: 'asset_request',
                    title: $approved ? NotificationText::make('Permintaan aset disetujui') : NotificationText::make('Permintaan aset ditolak'),
                    message: $approved
                        ? NotificationText::make('Permintaan :no (:qty × :item) disetujui oleh :decider.', $p)
                        : NotificationText::make('Permintaan :no (:item) ditolak oleh :decider. Alasan: :note', $p),
                    url: $url,
                    extra: ['request_id' => $request->id],
                ));
            }

            if (!$approved) {
                return;
            }

            // Petugas pencatat aset: siap dicatat.
            User::query()->where('company_id', $request->company_id)->where('status', 1)
                ->whereNotIn('id', array_filter([$request->requested_by]))
                ->get()
                ->filter(fn (User $u) => $u->hasPermission('asset.create') && (function () use ($u, $request) {
                    $b = BranchAccess::accessibleBranchIds($u);

                    return $b === null || in_array((int) $request->branch_id, $b, true);
                })())
                ->each(fn (User $u) => $u->notify(new GlobalNotification(
                    type: 'asset_request',
                    title: NotificationText::make('Permintaan aset siap dicatat', $p),
                    message: NotificationText::make('Permintaan :no (:qty × :item) sudah disetujui. Catat sebagai aset setelah barang diterima.', $p),
                    url: $url,
                    extra: ['request_id' => $request->id],
                )));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected function notifyDirectEntry(Asset $asset, User $by): void
    {
        try {
            $p = ['asset' => $asset->asset_name, 'code' => $asset->asset_code, 'by' => $by->name, 'reason' => $asset->entry_note ?? '-'];
            $fake = new AssetRequest(['company_id' => $asset->company_id, 'branch_id' => $asset->branch_id]);

            foreach ($this->approversFor($fake, (int) $by->id) as $user) {
                $user->notify(new GlobalNotification(
                    type: 'asset_direct_entry',
                    title: NotificationText::make('Aset diinput langsung tanpa permintaan', $p),
                    message: NotificationText::make(':by menambah :asset (:code) langsung. Alasan: :reason', $p),
                    url: route('assets.show', encryptId($asset->id), false),
                    extra: ['asset_id' => $asset->id],
                ));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
