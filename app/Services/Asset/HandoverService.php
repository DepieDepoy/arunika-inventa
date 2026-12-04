<?php

namespace App\Services\Asset;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\HandoverDocument;
use App\Models\User;
use App\Notifications\GlobalNotification;
use App\Support\NotificationText;
use App\Support\PlanFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * BAST (Berita Acara Serah Terima), fitur paket `handover_document`.
 *
 *  - assign / transfer : Pihak I = petugas yang menyerahkan, Pihak II = karyawan penerima.
 *                        Menunggu konfirmasi Pihak II ("Saya sudah menerima").
 *  - return            : Pihak I = karyawan yang mengembalikan, Pihak II = petugas pencatat.
 *                        Langsung terkonfirmasi (dicatat sendiri oleh penerima).
 *  - branch_transfer   : satu BAST berisi semua aset mutasi; Pihak I = pengirim,
 *                        Pihak II = penerima di cabang tujuan. Terkonfirmasi saat diterima.
 *
 * Pembuatan BAST tidak pernah menggagalkan proses utama (kesalahan hanya dilaporkan).
 */
class HandoverService
{
    /** Dimatikan sementara saat proses massal yang sudah membuat BAST sendiri (mutasi). */
    public static bool $suspended = false;

    /** Backfill data lama: BAST dibuat tanpa notifikasi lonceng/push. */
    public static bool $quiet = false;

    public function enabledFor(?int $companyId): bool
    {
        return $companyId && PlanFeatures::has($companyId, PlanFeatures::HANDOVER_DOCUMENT);
    }

    public function fromAssignment(AssetAssignment $assignment): ?HandoverDocument
    {
        if (self::$suspended || !in_array($assignment->assignment_type, ['assign', 'transfer', 'return'], true)) {
            return null;
        }

        try {
            $asset = Asset::query()->withoutGlobalScopes()->with('category:id,category_name')->find($assignment->asset_id);
            if (!$asset || !$this->enabledFor((int) $asset->company_id)) {
                return null;
            }

            $holder = User::query()->find($assignment->user_id);
            $officer = User::query()->find($assignment->created_by);
            $isReturn = $assignment->assignment_type === 'return';

            [$first, $second] = $isReturn ? [$holder, $officer] : [$officer, $holder];
            $selfService = $first && $second && (int) $first->id === (int) $second->id;
            $confirmed = $isReturn || $selfService || !$second;

            $document = $this->create((int) $asset->company_id, $asset->branch_id ? (int) $asset->branch_id : null, [
                'type' => $assignment->assignment_type,
                'asset_assignment_id' => $assignment->id,
                'first' => $first,
                'second' => $second,
                'items' => [$this->itemOf($asset)],
                'notes' => trim(implode(' — ', array_filter([$assignment->reason, $assignment->notes]))) ?: null,
                'handed_at' => $assignment->start_at ?? now(),
                'confirmed_by' => $confirmed ? ($second?->id ?? $officer?->id) : null,
            ]);

            if ($document->isPending() && !self::$quiet) {
                $this->notifyRecipient($document);
            }

            return $document;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function fromBranchTransfer(BranchTransfer $transfer, User $receiver): ?HandoverDocument
    {
        try {
            if (!$this->enabledFor((int) $transfer->company_id)) {
                return null;
            }

            $assetIds = $transfer->items()->pluck('asset_id');
            $items = Asset::query()->withoutGlobalScopes()->with('category:id,category_name')
                ->where('company_id', $transfer->company_id)
                ->whereIn('id', $assetIds)
                ->where('branch_id', $transfer->to_branch_id)
                ->get()
                ->map(fn (Asset $a) => $this->itemOf($a))
                ->values()
                ->all();

            if (!$items) {
                return null;
            }

            $from = Branch::query()->withTrashed()->find($transfer->from_branch_id);

            return $this->create((int) $transfer->company_id, (int) $transfer->to_branch_id, [
                'type' => 'branch_transfer',
                'branch_transfer_id' => $transfer->id,
                'first' => User::query()->find($transfer->sent_by),
                'second' => $receiver,
                'items' => $items,
                'notes' => trim(implode(' — ', array_filter([
                    __('Mutasi :no dari :from', ['no' => $transfer->transfer_no, 'from' => $from?->branch_name ?? '-']),
                    $transfer->notes,
                    $transfer->receive_notes,
                ]))),
                'handed_at' => $transfer->received_at ?? now(),
                'confirmed_by' => $receiver->id,
            ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Pihak II menyatakan sudah menerima aset (pengganti tanda tangan). */
    public function confirm(HandoverDocument $document, User $user, ?string $note = null): HandoverDocument
    {
        return DB::transaction(function () use ($document, $user, $note) {
            $locked = HandoverDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->second_party_id !== (int) $user->id) {
                abort(403, __('Hanya penerima yang dapat mengonfirmasi berita acara ini.'));
            }
            if (!$locked->isPending()) {
                throw ValidationException::withMessages(['document' => __('Berita acara ini sudah dikonfirmasi.')]);
            }

            $locked->update([
                'status' => 'confirmed',
                'confirmed_at' => now(),
                'confirmed_by' => $user->id,
                'confirm_note' => filled($note) ? mb_substr(trim((string) $note), 0, 500) : null,
            ]);

            \App\Support\NotificationCloser::markRead($user, 'handover', 'handover_id', (int) $locked->id);

            return $locked;
        });
    }

    /** BAST mutasi antar-cabang yang boleh dilihat user (pihak I/II atau pengelola aset). */
    public function forTransfer(BranchTransfer $transfer, User $user): ?HandoverDocument
    {
        if (!$this->enabledFor((int) $transfer->company_id)) {
            return null;
        }

        $doc = HandoverDocument::query()
            ->where('company_id', $transfer->company_id)
            ->where('branch_transfer_id', $transfer->id)
            ->latest('id')
            ->first();

        // Mutasi yang diterima sebelum fitur BAST aktif: dibuat saat detailnya dibuka.
        if (!$doc && $transfer->status === BranchTransfer::STATUS_RECEIVED && ($receiver = User::query()->find($transfer->received_by))) {
            $doc = $this->fromBranchTransfer($transfer, $receiver);
        }

        return $doc && $this->canView($doc, $user) ? $doc : null;
    }

    /**
     * Data sebelum fitur BAST aktif (php artisan bast:backfill):
     *  - mutasi antar-cabang yang sudah diterima  -> BAST mutasi (terkonfirmasi);
     *  - aset yang masih dipegang karyawan          -> BAST serah terima (menunggu konfirmasi karyawan).
     * Tanpa notifikasi; yang sudah punya BAST dilewati.
     *
     * @return array{transfers:int, assignments:int}
     */
    public function backfill(int $companyId): array
    {
        if (!$this->enabledFor($companyId)) {
            return ['transfers' => 0, 'assignments' => 0];
        }

        $done = ['transfers' => 0, 'assignments' => 0];
        self::$quiet = true;

        try {
            BranchTransfer::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('status', BranchTransfer::STATUS_RECEIVED)
                ->whereNotIn('id', HandoverDocument::query()->where('company_id', $companyId)->whereNotNull('branch_transfer_id')->select('branch_transfer_id'))
                ->orderBy('id')
                ->each(function (BranchTransfer $t) use (&$done) {
                    $receiver = User::query()->find($t->received_by);
                    if ($receiver && $this->fromBranchTransfer($t, $receiver)) {
                        $done['transfers']++;
                    }
                });

            AssetAssignment::query()->withoutGlobalScopes()
                ->whereNull('end_at')
                ->whereIn('assignment_type', ['assign', 'transfer'])
                ->whereIn('asset_id', DB::table('assets')->where('company_id', $companyId)->whereNull('deleted_at')->select('id'))
                ->whereNotIn('id', HandoverDocument::query()->where('company_id', $companyId)->whereNotNull('asset_assignment_id')->select('asset_assignment_id'))
                ->orderBy('id')
                ->each(function (AssetAssignment $a) use (&$done) {
                    if ($this->fromAssignment($a)) {
                        $done['assignments']++;
                    }
                });
        } finally {
            self::$quiet = false;
        }

        return $done;
    }

    /** Pihak I / II, atau pengelola aset (asset.edit) di cakupan cabangnya. */
    public function canView(HandoverDocument $doc, User $user): bool
    {
        if ((int) $doc->company_id !== (int) $user->company_id) {
            return false;
        }

        return in_array((int) $user->id, [(int) $doc->first_party_id, (int) $doc->second_party_id], true)
            || ($user->hasPermission('asset.edit') && \App\Support\BranchAccess::canAccessBranch($doc->branch_id ? (int) $doc->branch_id : null, $user));
    }

    public function pendingCountFor(User $user): int
    {
        return HandoverDocument::query()
            ->where('company_id', $user->company_id)
            ->where('second_party_id', $user->id)
            ->where('status', 'pending')
            ->count();
    }

    protected function create(int $companyId, ?int $branchId, array $data): HandoverDocument
    {
        $branch = $branchId ? Branch::query()->withTrashed()->find($branchId) : null;
        $title = fn (?User $u) => $u ? (trim((string) $u->job_title) ?: null) : null;

        return DB::transaction(function () use ($companyId, $branch, $data, $title) {
            DB::table('companies')->where('id', $companyId)->lockForUpdate()->value('id');
            $confirmedBy = $data['confirmed_by'] ?? null;

            return HandoverDocument::create([
                'company_id' => $companyId,
                'branch_id' => $branch?->id,
                'document_no' => $this->nextNumber($companyId),
                'type' => $data['type'],
                'asset_assignment_id' => $data['asset_assignment_id'] ?? null,
                'branch_transfer_id' => $data['branch_transfer_id'] ?? null,
                'entity_name' => $branch?->entityName() ?? \App\Models\Company::query()->whereKey($companyId)->value('company_name'),
                'branch_name' => $branch?->branch_name,
                'first_party_id' => $data['first']?->id,
                'first_party_name' => $data['first']?->name,
                'first_party_title' => $title($data['first']),
                'second_party_id' => $data['second']?->id,
                'second_party_name' => $data['second']?->name,
                'second_party_title' => $title($data['second']),
                'items' => $data['items'],
                'notes' => $data['notes'] ?? null,
                'handed_at' => $data['handed_at'],
                'status' => $confirmedBy ? 'confirmed' : 'pending',
                'confirmed_at' => $confirmedBy ? now() : null,
                'confirmed_by' => $confirmedBy,
            ]);
        });
    }

    protected function itemOf(Asset $asset): array
    {
        return [
            'asset_id' => $asset->id,
            'code' => $asset->asset_code,
            'name' => $asset->asset_name,
            'category' => $asset->category?->category_name,
            'brand' => trim(implode(' ', array_filter([$asset->brand, $asset->model]))) ?: null,
            'serial_number' => $asset->serial_number,
            'condition' => $asset->asset_condition,
            'location' => $asset->location,
        ];
    }

    protected function nextNumber(int $companyId): string
    {
        $prefix = 'BAST-' . now()->format('Ym') . '-';
        $last = HandoverDocument::query()->where('company_id', $companyId)->where('document_no', 'like', $prefix . '%')->orderByDesc('document_no')->value('document_no');

        return $prefix . str_pad((string) (($last ? (int) substr($last, strlen($prefix)) : 0) + 1), 4, '0', STR_PAD_LEFT);
    }

    protected function notifyRecipient(HandoverDocument $document): void
    {
        try {
            $user = User::query()->find($document->second_party_id);
            $item = $document->items[0] ?? [];

            $user?->notify(new GlobalNotification(
                type: 'handover',
                title: NotificationText::make('Serah terima aset: :no', ['no' => $document->document_no]),
                message: NotificationText::make(':by menyerahkan :asset kepada Anda. Mohon cek kondisinya lalu konfirmasi penerimaan.', [
                    'by' => $document->first_party_name ?? '-',
                    'asset' => trim(($item['name'] ?? '') . ' (' . ($item['code'] ?? '') . ')'),
                ]),
                url: route('handovers.index', [], false),
                extra: ['handover_id' => $document->id],
            ));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
