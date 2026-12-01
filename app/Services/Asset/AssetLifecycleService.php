<?php

namespace App\Services\Asset;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetDisposal;
use App\Models\AssetDisposalRequest;
use App\Models\AssetLocationHistory;
use App\Models\Maintenance;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceRequestLog;
use App\Models\User;
use App\Services\CompanyStorage;
use App\Support\AssetValuation;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pindah lokasi & penghapusan aset. Dipakai dashboard web dan API mobile
 * agar aturan dan riwayatnya selalu sama.
 */
class AssetLifecycleService
{
    /*
    |--------------------------------------------------------------------------
    | PINDAH LOKASI
    |--------------------------------------------------------------------------
    */

    public function moveLocation(Asset $asset, string $to, CarbonInterface|string|null $movedAt, ?string $notes, User $by): AssetLocationHistory
    {
        $this->ensureNotDisposed($asset);

        $to = trim(preg_replace('/\s+/', ' ', $to));
        $from = $asset->location !== null ? trim($asset->location) : null;

        if ($to === '') {
            throw ValidationException::withMessages(['location' => 'Lokasi baru wajib diisi.']);
        }

        if ($from !== null && mb_strtolower($from) === mb_strtolower($to)) {
            throw ValidationException::withMessages(['location' => 'Lokasi baru sama dengan lokasi saat ini.']);
        }

        $date = $movedAt ? Carbon::parse($movedAt)->startOfDay() : today();

        if ($date->isFuture()) {
            throw ValidationException::withMessages(['moved_at' => 'Tanggal pindah tidak boleh di masa depan.']);
        }

        return DB::transaction(function () use ($asset, $from, $to, $date, $notes, $by) {
            $history = AssetLocationHistory::create([
                'company_id' => $asset->company_id,
                'asset_id' => $asset->id,
                'from_location' => $from !== '' ? $from : null,
                'to_location' => $to,
                'moved_at' => $date,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'created_by' => $by->id,
            ]);

            $asset->update(['location' => $to]);

            return $history;
        });
    }

    /**
     * Daftar lokasi yang pernah dipakai perusahaan (untuk saran isian).
     *
     * @return array<int, string>
     */
    public function knownLocations(int $companyId, int $limit = 200): array
    {
        return Asset::query()
            ->where('company_id', $companyId)
            ->whereNotNull('location')
            ->where('location', '!=', '')
            ->select('location')
            ->groupBy('location')
            ->orderByRaw('COUNT(*) DESC')
            ->limit($limit)
            ->pluck('location')
            ->map(fn ($l) => trim($l))
            ->unique(fn ($l) => mb_strtolower($l))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | PENGHAPUSAN ASET
    |--------------------------------------------------------------------------
    */

    /**
     * Perkiraan nilai saat penghapusan (untuk pratinjau & penyimpanan).
     *
     * @return array{purchase_price: ?float, book_value: ?float, depreciated: ?float, proceeds: float, gain_loss: ?float}
     */
    public function valuation(Asset $asset, CarbonInterface|string|null $date, float $proceeds = 0): array
    {
        $at = $date ? Carbon::parse($date) : now();
        $price = $asset->purchase_price !== null ? (float) $asset->purchase_price : null;
        $book = AssetValuation::bookValue($asset, $at);

        // Tanpa data penyusutan, nilai buku = harga perolehan (sama seperti laporan).
        $bookValue = $book['value'] ?? $price;

        return [
            'purchase_price' => $price,
            'book_value' => $bookValue,
            'depreciated' => $book['depreciated'] ?? null,
            'proceeds' => $proceeds,
            'gain_loss' => $bookValue !== null ? round($proceeds - $bookValue, 2) : null,
        ];
    }

    /**
     * @param  array{disposal_type: string, disposal_date: string, proceeds?: float|int|string|null, notes?: ?string}  $data
     * @param  array{stored_document?: array{0: ?string, 1: ?string}, created_by?: ?int, approved_by?: ?int}  $options
     *         Dipakai saat pengajuan disetujui: berita acara yang sudah tersimpan, pengaju, dan penyetuju.
     */
    public function dispose(Asset $asset, array $data, ?UploadedFile $document, User $by, array $options = []): AssetDisposal
    {
        ['type' => $type, 'date' => $date, 'proceeds' => $proceeds, 'notes' => $notes, 'quantity' => $quantity] = $this->validatedDisposal($asset, $data);

        $storedByRequest = array_key_exists('stored_document', $options);
        [$documentPath, $documentName] = $storedByRequest ? $options['stored_document'] : $this->storeDocument($asset, $document);
        $createdBy = array_key_exists('created_by', $options) ? ($options['created_by'] ?? $by->id) : $by->id;
        $approvedBy = $options['approved_by'] ?? null;

        try {
            return DB::transaction(function () use ($asset, $type, $date, $notes, $proceeds, $quantity, $documentPath, $documentName, $by, $createdBy, $approvedBy) {
                $asset = Asset::query()->withoutGlobalScopes()->whereKey($asset->id)->lockForUpdate()->firstOrFail();
                $this->ensureNotDisposed($asset);

                // Aset kelompok, sebagian unit: hapuskan pecahannya, aset asal tetap aktif.
                if ($quantity < (int) $asset->quantity) {
                    $asset = $this->splitUnits($asset, $quantity);
                }

                $value = $this->valuation($asset, $date, $proceeds);

                $disposal = AssetDisposal::create([
                    'company_id' => $asset->company_id,
                    'asset_id' => $asset->id,
                    'disposal_type' => $type,
                    'quantity' => (int) $asset->quantity,
                    'disposal_date' => $date,
                    'purchase_price' => $value['purchase_price'],
                    'book_value' => $value['book_value'],
                    'proceeds' => $value['proceeds'],
                    'gain_loss' => $value['gain_loss'],
                    'holder_user_id' => $asset->responsible_user_id,
                    'previous_location' => $asset->location,
                    'previous_status' => in_array((int) $asset->status, [Asset::STATUS_INACTIVE, Asset::STATUS_ACTIVE], true) ? (int) $asset->status : Asset::STATUS_ACTIVE,
                    'notes' => $notes,
                    'document_path' => $documentPath,
                    'document_name' => $documentName,
                    'created_by' => $createdBy,
                    'approved_by' => $approvedBy,
                    'approved_at' => $approvedBy ? now() : null,
                ]);

                $reason = 'Aset dihapuskan: ' . $disposal->typeLabel();

                $this->closeAssignment($asset, $date, $reason, $by);
                $this->closeMaintenance($asset, $reason, $by);

                $asset->update([
                    'status' => Asset::STATUS_DISPOSED,
                    'disposed_at' => $date,
                    'responsible_user_id' => null,
                    'next_maintenance_date' => null,
                ]);

                return $disposal;
            });
        } catch (\Throwable $e) {
            // Transaksi gagal: jangan tinggalkan file berita acara tanpa data
            // (kecuali file milik pengajuan, yang tetap dipakai pengajuan itu).
            if ($documentPath && !$storedByRequest) {
                @unlink(storage_path('app/public/' . $documentPath));
            }

            throw $e;
        }
    }

    /**
     * Aturan data penghapusan (dipakai penghapusan langsung & pengajuan).
     *
     * @return array{type: string, date: Carbon, proceeds: float, notes: ?string}
     */
    protected function validatedDisposal(Asset $asset, array $data): array
    {
        $this->ensureNotDisposed($asset);

        $type = $data['disposal_type'];

        if (!array_key_exists($type, AssetDisposal::TYPES)) {
            throw ValidationException::withMessages(['disposal_type' => 'Alasan penghapusan tidak valid.']);
        }

        $date = Carbon::parse($data['disposal_date'])->startOfDay();

        if ($date->isFuture()) {
            throw ValidationException::withMessages(['disposal_date' => 'Tanggal penghapusan tidak boleh di masa depan.']);
        }

        if ($asset->purchase_date && $date->lt($asset->purchase_date->copy()->startOfDay())) {
            throw ValidationException::withMessages(['disposal_date' => 'Tanggal penghapusan tidak boleh sebelum tanggal pembelian (' . $asset->purchase_date->translatedFormat('d M Y') . ').']);
        }

        $proceeds = max(0, (float) ($data['proceeds'] ?? 0));
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null;

        if ($type === 'other' && $notes === null) {
            throw ValidationException::withMessages(['notes' => 'Jelaskan alasan penghapusan pada catatan.']);
        }

        // Aset kelompok: jumlah unit yang dihapus (bawaan semua unit).
        $total = max(1, (int) ($asset->quantity ?? 1));
        $quantity = isset($data['quantity']) && $data['quantity'] !== '' && $data['quantity'] !== null ? (int) $data['quantity'] : $total;

        if ($quantity < 1 || $quantity > $total) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah unit yang dihapus harus antara 1 dan ' . $total . '.']);
        }

        return ['type' => $type, 'date' => $date, 'proceeds' => $proceeds, 'notes' => $notes, 'quantity' => $quantity];
    }

    /**
     * Penghapusan sebagian aset kelompok: pisahkan $quantity unit menjadi aset baru
     * (kode asal + "-H1", "-H2", ...) dengan nilai proporsional. Aset asal berkurang
     * jumlah & nilainya. Panggil di dalam transaksi dengan aset yang sudah dikunci.
     */
    protected function splitUnits(Asset $asset, int $quantity): Asset
    {
        $total = max(1, (int) $asset->quantity);
        $ratio = $quantity / $total;
        $price = $asset->purchase_price !== null ? round((float) $asset->purchase_price * $ratio, 2) : null;
        $residual = round((float) ($asset->residual_value ?? 0) * $ratio, 2);

        $n = 1;
        do {
            $code = $asset->asset_code . '-H' . $n++;
        } while (Asset::query()->withoutGlobalScopes()->withTrashed()->where('company_id', $asset->company_id)->where('asset_code', $code)->exists());

        $part = $asset->replicate(['qr_token', 'qr_generated_at', 'disposed_at']);
        $part->fill([
            'asset_code' => $code,
            'quantity' => $quantity,
            'purchase_price' => $price,
            'residual_value' => $residual,
            'split_from_id' => $asset->id,
            'responsible_user_id' => null,
            'qr_token' => \Illuminate\Support\Str::random(40),
            'entry_note' => trim('Dipisah dari ' . $asset->asset_code . ' untuk penghapusan ' . $quantity . ' unit.'),
        ]);
        $part->save();

        $asset->update([
            'quantity' => $total - $quantity,
            'purchase_price' => $asset->purchase_price !== null ? round((float) $asset->purchase_price - (float) $price, 2) : null,
            'residual_value' => round((float) ($asset->residual_value ?? 0) - $residual, 2),
        ]);

        return $part;
    }

    /*
    |--------------------------------------------------------------------------
    | PENGAJUAN PENGHAPUSAN (bila perusahaan mengaktifkan approval)
    |--------------------------------------------------------------------------
    */

    /**
     * Ajukan penghapusan. Aset belum berubah sampai pengajuan disetujui.
     */
    public function requestDisposal(Asset $asset, array $data, ?UploadedFile $document, User $by): AssetDisposalRequest
    {
        ['type' => $type, 'date' => $date, 'proceeds' => $proceeds, 'notes' => $notes, 'quantity' => $quantity] = $this->validatedDisposal($asset, $data);

        if (AssetDisposalRequest::query()->withoutGlobalScopes()->where('asset_id', $asset->id)->pending()->exists()) {
            throw ValidationException::withMessages(['asset' => 'Aset ini sudah punya pengajuan penghapusan yang menunggu persetujuan.']);
        }

        $value = $this->valuation($asset, $date, $proceeds);
        // Aset kelompok, sebagian unit: nilai buku proporsional.
        if ($quantity < (int) $asset->quantity && $value['book_value'] !== null) {
            $value['book_value'] = round((float) $value['book_value'] * $quantity / max(1, (int) $asset->quantity), 2);
        }
        [$documentPath, $documentName] = $this->storeDocument($asset, $document);

        // Approval berjenjang (fitur paket): penyetuju ditentukan dari rantai atasan pengaju.
        // Bila tidak ada satu pun penyetuju yang ditemukan, kembali ke approval biasa (berdasarkan hak akses).
        $company = $asset->company()->first();
        $resolved = $company && $this->chain()->enabledFor($company, 'disposal')
            ? $this->chain()->resolve($by, $company->approvalSteps('disposal'))
            : [];

        try {
            $request = DB::transaction(function () use ($asset, $type, $date, $proceeds, $notes, $value, $documentPath, $documentName, $by, $resolved, $quantity) {
                // Kunci baris perusahaan agar nomor pengajuan tidak dobel.
                DB::table('companies')->where('id', $asset->company_id)->lockForUpdate()->value('id');

                $request = AssetDisposalRequest::create([
                    'company_id' => $asset->company_id,
                    'asset_id' => $asset->id,
                    'request_no' => $this->nextRequestNo((int) $asset->company_id),
                    'disposal_type' => $type,
                    'quantity' => $quantity < (int) $asset->quantity ? $quantity : null,
                    'disposal_date' => $date,
                    'proceeds' => $proceeds,
                    'book_value' => $value['book_value'],
                    'notes' => $notes,
                    'document_path' => $documentPath,
                    'document_name' => $documentName,
                    'status' => AssetDisposalRequest::STATUS_PENDING,
                    'requested_by' => $by->id,
                ]);

                if ($resolved) {
                    $this->chain()->start($request, (int) $asset->company_id, $resolved);
                }

                return $request;
            });
        } catch (\Throwable $e) {
            if ($documentPath) {
                @unlink(storage_path('app/public/' . $documentPath));
            }

            throw $e;
        }

        if ($resolved) {
            $this->notifyStepApprover($request, $by);
        } else {
            $this->notifyApprovers($request, $by);
        }

        return $request;
    }

    /**
     * Setujui pengajuan: aset dihapuskan sekarang dengan proses yang sama seperti penghapusan langsung.
     * Nilai buku dihitung ulang pada tanggal penghapusan yang diajukan.
     */
    public function approveDisposalRequest(AssetDisposalRequest $request, User $approver, ?string $note = null): ?AssetDisposal
    {
        $forwarded = false;

        $disposal = DB::transaction(function () use ($request, $approver, $note, &$forwarded) {
            $request = AssetDisposalRequest::query()->withoutGlobalScopes()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->ensureDecidable($request, $approver);

            // Approval berjenjang: hanya penyetuju tahap berjalan; bila masih ada tahap berikutnya,
            // pengajuan diteruskan dan aset belum dihapuskan.
            if ($this->chain()->hasSteps($request) && $this->chain()->approveCurrent($request, $approver, $note)) {
                $forwarded = true;

                return null;
            }

            $asset = Asset::query()->withoutGlobalScopes()->whereKey($request->asset_id)->firstOrFail();

            $disposal = $this->dispose($asset, [
                'disposal_type' => $request->disposal_type,
                'disposal_date' => $request->disposal_date->toDateString(),
                'proceeds' => (float) $request->proceeds,
                'notes' => $request->notes,
                'quantity' => $request->quantity,
            ], null, $approver, [
                'stored_document' => [$request->document_path, $request->document_name],
                'created_by' => $request->requested_by,
                'approved_by' => $approver->id,
            ]);

            $request->update([
                'status' => AssetDisposalRequest::STATUS_APPROVED,
                'decided_by' => $approver->id,
                'decided_at' => now(),
                'decision_note' => $this->cleanNote($note),
                'asset_disposal_id' => $disposal->id,
            ]);

            return $disposal;
        });

        if ($forwarded) {
            $this->notifyStepApprover($request->fresh(), $approver);

            return null;
        }

        $this->notifyRequester($request->fresh(), true);

        return $disposal;
    }

    public function rejectDisposalRequest(AssetDisposalRequest $request, User $approver, string $note): AssetDisposalRequest
    {
        $note = $this->cleanNote($note);

        if ($note === null || mb_strlen($note) < 5) {
            throw ValidationException::withMessages(['decision_note' => 'Alasan penolakan wajib diisi (minimal 5 karakter).']);
        }

        $request = DB::transaction(function () use ($request, $approver, $note) {
            $request = AssetDisposalRequest::query()->withoutGlobalScopes()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->ensureDecidable($request, $approver);

            if ($this->chain()->hasSteps($request)) {
                $this->chain()->rejectCurrent($request, $approver, $note);
            }

            $request->update([
                'status' => AssetDisposalRequest::STATUS_REJECTED,
                'decided_by' => $approver->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            return $request;
        });

        $this->notifyRequester($request, false);

        return $request;
    }

    /** Pengaju menarik kembali pengajuannya sebelum diputuskan. */
    public function withdrawDisposalRequest(AssetDisposalRequest $request, User $by): AssetDisposalRequest
    {
        if (!$request->isPending()) {
            throw ValidationException::withMessages(['request' => 'Pengajuan ini sudah diputuskan sehingga tidak bisa ditarik.']);
        }

        if ((int) $request->requested_by !== (int) $by->id) {
            throw ValidationException::withMessages(['request' => 'Hanya pengaju yang bisa menarik pengajuan ini.']);
        }

        DB::transaction(function () use ($request, $by) {
            $request->update([
                'status' => AssetDisposalRequest::STATUS_WITHDRAWN,
                'decided_by' => $by->id,
                'decided_at' => now(),
            ]);

            $this->chain()->cancelOpen($request);
        });

        return $request;
    }

    protected function ensureDecidable(AssetDisposalRequest $request, User $approver): void
    {
        if (!$request->isPending()) {
            throw ValidationException::withMessages(['request' => 'Pengajuan ini sudah diputuskan sebelumnya.']);
        }

        // Prinsip 4 mata: pengaju tidak boleh menyetujui pengajuannya sendiri.
        if ((int) $request->requested_by === (int) $approver->id) {
            throw ValidationException::withMessages(['request' => 'Pengajuan Anda sendiri harus diputuskan oleh pengguna lain yang berhak menyetujui.']);
        }

        // Tanpa approval berjenjang: hanya pemilik hak "Menyetujui penghapusan aset".
        // (Dengan approval berjenjang, penyetuju dicek per tahap di ApprovalChain.)
        if (!$this->chain()->hasSteps($request) && !$approver->hasPermission('asset.dispose_approve')) {
            throw ValidationException::withMessages(['request' => 'Anda tidak memiliki hak untuk menyetujui pengajuan ini.']);
        }
    }

    protected function chain(): \App\Services\Approval\ApprovalChain
    {
        return app(\App\Services\Approval\ApprovalChain::class);
    }

    protected function cleanNote(?string $note): ?string
    {
        $note = $note !== null ? trim($note) : '';

        return $note === '' ? null : Str::limit($note, 490, '');
    }

    /** Nomor pengajuan per perusahaan: PH-YYYYMM-0001. */
    protected function nextRequestNo(int $companyId): string
    {
        $prefix = 'PH-' . now()->format('Ym') . '-';
        $last = AssetDisposalRequest::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('request_no', 'like', $prefix . '%')
            ->orderByDesc('request_no')
            ->value('request_no');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Pengguna yang boleh memutuskan pengajuan: punya hak asset.dispose_approve,
     * aktif, bisa mengakses cabang aset, dan bukan pengaju.
     */
    public function approversFor(AssetDisposalRequest $request): \Illuminate\Support\Collection
    {
        $asset = Asset::query()->withoutGlobalScopes()->find($request->asset_id);

        return User::query()
            ->where('company_id', $request->company_id)
            ->where('status', 1)
            ->where('id', '!=', $request->requested_by)
            ->whereHas('role', fn ($r) => $r->where('status', 1)->where(fn ($w) => $w
                ->where('role_code', 'administrator')
                ->orWhereHas('permissions', fn ($p) => $p->where('permission_code', 'asset.dispose_approve'))))
            ->get()
            ->filter(function (User $user) use ($asset) {
                if (!$user->hasPermission('asset.dispose_approve')) {
                    return false;
                }
                $branches = \App\Support\BranchAccess::accessibleBranchIds($user);

                return $branches === null || ($asset && in_array((int) $asset->branch_id, $branches, true));
            })
            ->values();
    }

    protected function notifyApprovers(AssetDisposalRequest $request, User $by): void
    {
        try {
            $asset = $request->asset;
            $params = ['no' => $request->request_no, 'asset' => $asset?->asset_name ?? '-', 'code' => $asset?->asset_code ?? '-', 'by' => $by->name, 'type' => $request->typeLabel()];

            foreach ($this->approversFor($request) as $user) {
                $user->notify(new \App\Notifications\GlobalNotification(
                    type: 'asset_disposal_request',
                    title: \App\Support\NotificationText::make('Pengajuan penghapusan aset :no', $params),
                    message: \App\Support\NotificationText::make(':by mengajukan penghapusan :asset (:code) karena :type. Mohon disetujui atau ditolak.', $params),
                    url: route('assets.disposals.requests', [], false),
                    extra: ['request_id' => $request->id],
                ));
            }
        } catch (\Throwable $e) {
            // Notifikasi gagal tidak boleh membatalkan pengajuan.
            report($e);
        }
    }

    /** Approval berjenjang: hanya penyetuju tahap yang sedang berjalan yang diberi tahu. */
    protected function notifyStepApprover(AssetDisposalRequest $request, User $by): void
    {
        try {
            $step = $this->chain()->current($request);
            $user = $step?->approver;
            if (!$user) {
                return;
            }

            $asset = Asset::query()->withoutGlobalScopes()->find($request->asset_id);
            $params = ['no' => $request->request_no, 'asset' => $asset?->asset_name ?? '-', 'code' => $asset?->asset_code ?? '-', 'by' => $request->requester?->name ?? $by->name, 'type' => $request->typeLabel()];

            $user->notify(new \App\Notifications\GlobalNotification(
                type: 'asset_disposal_request',
                title: \App\Support\NotificationText::make('Pengajuan penghapusan aset :no', $params),
                message: \App\Support\NotificationText::make(':by mengajukan penghapusan :asset (:code) karena :type. Mohon disetujui atau ditolak.', $params),
                url: route('approvals.index', [], false),
                extra: ['request_id' => $request->id, 'step' => $step->step_no],
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected function notifyRequester(AssetDisposalRequest $request, bool $approved): void
    {
        try {
            $requester = $request->requester;
            if (!$requester || (int) $requester->id === (int) $request->decided_by) {
                return;
            }

            $asset = $request->asset;
            $params = ['no' => $request->request_no, 'asset' => $asset?->asset_name ?? '-', 'by' => $request->decider?->name ?? '-', 'note' => $request->decision_note ?? '-'];

            $requester->notify(new \App\Notifications\GlobalNotification(
                type: 'asset_disposal_request',
                title: $approved
                    ? \App\Support\NotificationText::make('Penghapusan aset disetujui')
                    : \App\Support\NotificationText::make('Penghapusan aset ditolak'),
                message: $approved
                    ? \App\Support\NotificationText::make('Pengajuan :no untuk :asset disetujui oleh :by. Aset sudah dihapuskan.', $params)
                    : \App\Support\NotificationText::make('Pengajuan :no untuk :asset ditolak oleh :by. Alasan: :note', $params),
                url: $asset ? route('assets.show', ['id' => encryptId($asset->id), 'tab' => 'disposal'], false) : route('assets.disposals.requests', [], false),
                extra: ['request_id' => $request->id],
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Batalkan penghapusan (mis. salah input). Aset kembali ke status sebelumnya.
     * Pemegang & jadwal maintenance tidak dipulihkan otomatis (atur ulang manual).
     */
    public function cancelDisposal(AssetDisposal $disposal, string $reason, User $by): Asset
    {
        if ($disposal->isCancelled()) {
            throw ValidationException::withMessages(['disposal' => 'Penghapusan ini sudah dibatalkan sebelumnya.']);
        }

        return DB::transaction(function () use ($disposal, $reason, $by) {
            $asset = Asset::query()->whereKey($disposal->asset_id)->lockForUpdate()->firstOrFail();

            $disposal->update([
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancel_reason' => Str::limit(trim($reason), 490, ''),
            ]);

            $asset->update([
                'status' => $disposal->previous_status ?? Asset::STATUS_ACTIVE,
                'disposed_at' => null,
            ]);

            return $asset;
        });
    }

    public function ensureNotDisposed(Asset $asset): void
    {
        if ($asset->isDisposed()) {
            throw ValidationException::withMessages([
                'asset' => 'Aset ini sudah dihapuskan sehingga tidak dapat diubah. Batalkan penghapusan terlebih dahulu bila diperlukan.',
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | INTERNAL
    |--------------------------------------------------------------------------
    */

    /** Pemegang terakhir dicatat mengembalikan aset (riwayat tidak ditimpa). */
    protected function closeAssignment(Asset $asset, CarbonInterface $date, string $reason, User $by): void
    {
        if (!$asset->responsible_user_id) {
            return;
        }

        $active = AssetAssignment::query()
            ->where('asset_id', $asset->id)
            ->whereNull('end_at')
            ->where('assignment_type', '!=', 'return')
            ->latest('start_at')
            ->first();

        $endAt = $date->copy()->setTimeFrom(now());

        if ($active) {
            $active->update(['end_at' => $endAt]);
        }

        AssetAssignment::create([
            'asset_id' => $asset->id,
            'user_id' => $active?->user_id ?? $asset->responsible_user_id,
            'start_at' => $endAt,
            'end_at' => null,
            'assignment_type' => 'return',
            'reason' => Str::limit($reason, 250, ''),
            'notes' => null,
            'created_by' => $by->id,
        ]);
    }

    /** Jadwal maintenance & request yang masih terbuka dibatalkan. */
    protected function closeMaintenance(Asset $asset, string $reason, User $by): void
    {
        Maintenance::query()
            ->where('asset_id', $asset->id)
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->update(['status' => 'cancelled', 'updated_at' => now()]);

        MaintenanceRequest::query()
            ->where('asset_id', $asset->id)
            ->whereIn('status', ['pending', 'in_progress'])
            ->get()
            ->each(function (MaintenanceRequest $request) use ($reason, $by) {
                $request->update(['status' => 'cancelled']);

                MaintenanceRequestLog::create([
                    'maintenance_request_id' => $request->id,
                    'user_id' => $by->id,
                    'note' => 'Dibatalkan otomatis. ' . $reason . '.',
                ]);
            });
    }

    /**
     * Berita acara / bukti (PDF/JPG/PNG) disimpan bersama dokumen perusahaan
     * sehingga ikut dihitung dalam kuota storage.
     *
     * @return array{0: ?string, 1: ?string}
     */
    protected function storeDocument(Asset $asset, ?UploadedFile $file): array
    {
        if (!$file) {
            return [null, null];
        }

        $check = CompanyStorage::checkUpload((int) $asset->company_id, [$file]);

        if (!$check['allowed']) {
            throw ValidationException::withMessages(['document' => $check['message']]);
        }

        $companyCode = $asset->company?->company_code ?: 'company-' . $asset->company_id;
        $folder = 'documents/' . $companyCode . '/assets/disposal/' . now()->format('Y/m');
        $name = Str::slug($asset->asset_code ?: 'asset') . '-' . Str::uuid() . '.' . strtolower($file->getClientOriginalExtension() ?: 'pdf');

        $target = storage_path('app/public/' . $folder);

        if (!is_dir($target)) {
            mkdir($target, 0755, true);
        }

        $file->move($target, $name);

        return [$folder . '/' . $name, Str::limit($file->getClientOriginalName(), 250, '')];
    }
}
