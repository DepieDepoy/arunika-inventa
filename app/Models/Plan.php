<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = [
        'plan_code',
        'plan_name',
        'description',
        'description_en',
        'price_monthly',
        'price_yearly',
        'trial_days',
        'max_users',
        'max_assets',
        'max_branches',
        'max_storage_bytes',
        // Kode fitur premium yang termasuk paket (lihat App\Support\PlanFeatures).
        'features',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'trial_days' => 'integer',
            'max_users' => 'integer',
            'max_assets' => 'integer',
            'max_branches' => 'integer',
            'status' => 'integer',
            'features' => 'array',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function hasFeature(string $feature): bool
    {
        return in_array($feature, (array) ($this->features ?? []), true);
    }


}