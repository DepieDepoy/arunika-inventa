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

    /** Status yang masih perlu ditindaklanjuti: selalu tampil, tidak ikut disaring periode. */
    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_APPROVED];

    /** Pilihan periode daftar (hari) — bawaan 90 hari. */
    public const PERIODS = [
        '30' => '30 hari terakhir',
        '90' => '3 bulan terakhir',
        '180' => '6 bulan terakhir',
        '365' => '1 tahun terakhir',
        'custom' => 'Pilih tanggal',
    ];

    public const DEFAULT_PERIOD = '90';

    /**
     * Rentang tanggal pengajuan dari input period / from / to.
     *
     * @return array{0: string, 1: \Carbon\Carbon, 2: \Carbon\Carbon} [period, dari, sampai]
     */
    public static function periodRange(?string $period, ?string $from = null, ?string $to = null): array
    {
        $period = array_key_exists((string) $period, self::PERIODS) ? (string) $period : self::DEFAULT_PERIOD;

        if ($period === 'custom') {
            try {
                $start = $from ? \Carbon\Carbon::parse($from)->startOfDay() : now()->subDays(90)->startOfDay();
                $end = $to ? \Carbon\Carbon::parse($to)->endOfDay() : now()->endOfDay();
            } catch (\Throwable) {
                return self::periodRange(self::DEFAULT_PERIOD);
            }

            return $start->gt($end) ? ['custom', $end->copy()->startOfDay(), $start->copy()->endOfDay()] : ['custom', $start, $end];
        }

        return [$period, now()->subDays((int) $period - 1)->startOfDay(), now()->endOfDay()];
    }

    /** Permintaan terbuka (berapa pun umurnya) + yang diajukan dalam rentang. */
    public function scopeInPeriod(Builder $query, \Carbon\Carbon $from, \Carbon\Carbon $to): Builder
    {
        return $query->where(fn ($q) => $q
            ->whereIn('status', self::OPEN_STATUSES)
            ->orWhereBetween('created_at', [$from, $to]));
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
