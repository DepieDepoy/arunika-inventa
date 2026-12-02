<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Voucher potongan pembelian paket (Backoffice > Voucher).
 * type = percent (value 1–100, opsional max_discount) atau fixed (value = rupiah).
 */
class Voucher extends Model
{
    public const TYPES = [
        'percent' => 'Persentase (%)',
        'fixed' => 'Potongan nominal (Rp)',
    ];

    /** Jenis pembelian yang bisa memakai voucher. */
    public const PURCHASE_TYPES = [
        'subscription' => 'Beli / perpanjang paket',
        'upgrade' => 'Upgrade sekarang',
        'addon' => 'Tambah kapasitas',
    ];

    public const CYCLES = [
        'monthly' => 'Bulanan',
        'yearly' => 'Tahunan',
    ];

    /** Status transaksi yang dihitung sebagai pemakaian voucher. */
    public const USED_STATUSES = ['pending', 'success', 'settlement', 'capture', 'paid'];

    protected $fillable = [
        'code', 'name', 'description', 'type', 'value', 'max_discount', 'min_purchase',
        'applies_to', 'plan_ids', 'billing_cycle', 'starts_at', 'ends_at',
        'usage_limit', 'per_company_limit', 'is_active', 'created_by',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'min_purchase' => 'decimal:2',
        'applies_to' => 'array',
        'plan_ids' => 'array',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'usage_limit' => 'integer',
        'per_company_limit' => 'integer',
        'is_active' => 'boolean',
    ];

    public function setCodeAttribute($value): void
    {
        $this->attributes['code'] = strtoupper(trim((string) $value));
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /** Pemakaian (transaksi menunggu bayar + lunas). */
    public function usedCount(?int $companyId = null): int
    {
        return $this->transactions()
            ->whereIn('transaction_status', self::USED_STATUSES)
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->count();
    }

    /** Contoh: "10% (maks. Rp50.000)" / "Rp100.000". */
    public function label(): string
    {
        $rp = fn ($v) => 'Rp' . number_format((float) $v, 0, ',', '.');

        if ($this->type === 'percent') {
            $pct = rtrim(rtrim(number_format((float) $this->value, 2, ',', '.'), '0'), ',') . '%';

            return $this->max_discount ? $pct . ' (maks. ' . $rp($this->max_discount) . ')' : $pct;
        }

        return $rp($this->value);
    }

    /** Status untuk ditampilkan di backoffice. */
    public function statusLabel(): array
    {
        if (!$this->is_active) {
            return ['Nonaktif', 'secondary'];
        }
        if ($this->starts_at && $this->starts_at->isFuture()) {
            return ['Terjadwal', 'info'];
        }
        if ($this->ends_at && $this->ends_at->isPast()) {
            return ['Berakhir', 'secondary'];
        }

        return ['Aktif', 'success'];
    }
}
