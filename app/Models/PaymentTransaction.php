<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    use \App\Models\Concerns\Auditable;

    protected string $auditModule = 'payment';

    protected array $auditExclude = ['midtrans_response', 'qr_string'];

    protected $fillable = [
        // RELATION
        'company_id',
        'subscription_id',
        'plan_id',
        'created_by',

        // TRANSACTION
        'order_id',
        'purchase_type',
        'plan_name',
        'billing_cycle',

        // PRICE BREAKDOWN
        'package_price',
        'storage_addon_gb',
        'storage_addon_bytes',
        'storage_addon_price',
        'prorated_days',
        'duration_months',
        'discount_amount',
        'voucher_id',
        'voucher_code',
        'voucher_discount',
        'subtotal_amount',
        'tax_name',
        'tax_rate',
        'tax_amount',
        'gross_amount',

        // PAYMENT STATUS
        'midtrans_transaction_id',
        'payment_type',
        'transaction_status',
        'fraud_status',

        // PAYMENT DETAILS
        'va_number',
        'bank',
        'qr_string',
        'payment_url',

        // PAYMENT TIMESTAMPS
        'transaction_time',
        'settlement_time',
        'expiry_time',

        // GATEWAY RESPONSE
        'midtrans_response',
    ];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    protected function casts(): array
    {
        return [
            // PRICE
            'package_price'       => 'decimal:2',
            'storage_addon_gb'    => 'decimal:2',
            'storage_addon_price' => 'decimal:2',
            'discount_amount'     => 'decimal:2',
            'voucher_discount'    => 'decimal:2',
            'subtotal_amount'     => 'decimal:2',
            'tax_rate'            => 'decimal:2',
            'tax_amount'          => 'decimal:2',
            'gross_amount'        => 'decimal:2',
            'storage_addon_bytes' => 'integer',
            'prorated_days'       => 'integer',

            // DATETIME
            'transaction_time' => 'datetime',
            'settlement_time'  => 'datetime',
            'expiry_time'      => 'datetime',

            // GATEWAY RESPONSE
            'midtrans_response' => 'array',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * Item add-on yang dibeli dalam transaksi ini.
     */
    public function addons(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SubscriptionAddon::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** User yang membuat transaksi (diisi otomatis saat dibuat dari dashboard). */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function booted(): void
    {
        static::creating(function (self $transaction) {
            if (! $transaction->created_by && auth()->guard('web')->check()) {
                $transaction->created_by = auth()->guard('web')->id();
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | PAYMENT STATUS HELPERS
    |--------------------------------------------------------------------------
    */

    public function isPending(): bool
    {
        return $this->transaction_status === 'pending';
    }

    public function isPaid(): bool
    {
        return in_array(
            strtolower((string) $this->transaction_status),
            ['success', 'settlement', 'capture', 'paid'],
            true
        );
    }

    public function isFailed(): bool
    {
        return in_array($this->transaction_status, [
            'deny',
            'cancel',
            'expire',
            'expired',
            'failure',
            'failed',
        ], true);
    }
}
