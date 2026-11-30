<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Permintaan aset baru. Setelah disetujui, aset dicatat dari permintaan ini
 * (assets.asset_request_id) sampai jumlahnya terpenuhi.
 */
class AssetRequest extends Model
{
    use \App\Models\Concerns\Auditable;

    protected string $auditModule = 'asset_request';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_WITHDRAWN = 'withdrawn';
    public const STATUS_FULFILLED = 'fulfilled';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu persetujuan',
        self::STATUS_APPROVED => 'Disetujui · belum dicatat',
        self::STATUS_FULFILLED => 'Sudah dicatat',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_WITHDRAWN => 'Ditarik',
    ];

    protected $fillable = [
        'company_id', 'branch_id', 'request_no', 'item_name', 'category_id', 'quantity', 'estimated_price',
        'location', 'for_user_id', 'needed_by', 'reason', 'document_path', 'document_name', 'status',
        'requested_by', 'decided_by', 'decided_at', 'decision_note', 'fulfilled_quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'fulfilled_quantity' => 'integer',
        'estimated_price' => 'decimal:2',
        'needed_by' => 'date',
        'decided_at' => 'datetime',
    ];

    public function auditLabel(): ?string
    {
        return $this->request_no . ' · ' . $this->item_name;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function forUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'for_user_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class)->withoutGlobalScopes();
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** Disetujui & masih ada unit yang belum dicatat sebagai aset. */
    public function isOpenForFulfillment(): bool
    {
        return $this->status === self::STATUS_APPROVED && $this->fulfilled_quantity < $this->quantity;
    }

    public function remainingQuantity(): int
    {
        return max(0, (int) $this->quantity - (int) $this->fulfilled_quantity);
    }

    public function totalEstimate(): float
    {
        return (float) $this->estimated_price * (int) $this->quantity;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
