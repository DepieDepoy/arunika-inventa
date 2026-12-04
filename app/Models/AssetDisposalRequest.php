<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengajuan penghapusan aset (bila perusahaan mengaktifkan approval).
 * Aset baru benar-benar dihapuskan (asset_disposals) setelah pengajuan disetujui.
 */
class AssetDisposalRequest extends Model
{
    use \App\Models\Concerns\Auditable;
    use \App\Models\Concerns\ScopedByAssetBranch;

    protected string $auditModule = 'asset_disposal_request';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu persetujuan',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_WITHDRAWN => 'Ditarik',
    ];

    protected $fillable = [
        'company_id', 'asset_id', 'request_no', 'disposal_type', 'quantity', 'disposal_date', 'proceeds', 'book_value',
        'notes', 'document_path', 'document_name', 'status', 'requested_by', 'decided_by', 'decided_at',
        'decision_note', 'asset_disposal_id',
    ];

    protected $casts = [
        'disposal_date' => 'date',
        'proceeds' => 'decimal:2',
        'book_value' => 'decimal:2',
        'decided_at' => 'datetime',
    ];

    public function auditLabel(): ?string
    {
        return $this->request_no . ' · ' . $this->asset?->asset_name;
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withTrashed();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function disposal(): BelongsTo
    {
        return $this->belongsTo(AssetDisposal::class, 'asset_disposal_id');
    }

    /**
     * Multi-PT / cabang: hanya pengajuan atas aset di cabang yang boleh diakses user
     * (plus pengajuannya sendiri). User kantor pusat: semua.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $branches = \App\Support\BranchAccess::accessibleBranchIds($user);

        return $query->when($branches !== null, fn ($q) => $q->where(fn ($w) => $w
            ->whereIn('asset_id', \Illuminate\Support\Facades\DB::table('assets')->whereIn('branch_id', $branches ?: [0])->select('id'))
            ->orWhere('requested_by', $user->id)));
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function typeLabel(): string
    {
        return AssetDisposal::TYPES[$this->disposal_type] ?? ucfirst((string) $this->disposal_type);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
