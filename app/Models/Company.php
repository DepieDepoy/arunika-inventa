<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Company Model
 *
 * @property int $id
 * @property string $company_name
 * @property string $company_code
 * @property int $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Company extends Model
{
    use \App\Models\Concerns\Auditable;

    protected string $auditModule = 'company';

    public function auditCompanyId(): ?int
    {
        return $this->getKey();
    }

    /**
     * Mass assignable attributes.
     */
    protected $fillable = [
        'company_name',
        'company_code',
        'status',
        'subscription_plan',
        'subscription_status',
        'started_at',
        'expired_at',
    ];

    protected $casts = [
        'disposal_requires_approval' => 'boolean',
        'approval_flows' => 'array',
        'asset_requires_approval' => 'boolean',
        'asset_direct_max_price' => 'decimal:2',
        'maintenance_requires_confirmation' => 'boolean',
        'maintenance_confirm_days' => 'integer',
    ];

    /** Aset baru harus diajukan lewat Permintaan Aset (diatur admin di Profil Perusahaan). */
    public function requiresAssetApproval(): bool
    {
        return (bool) $this->asset_requires_approval;
    }

    /**
     * ID level minimal per tahap untuk proses tertentu (mis. 'disposal').
     * Kosong = approval berjenjang tidak dipakai untuk proses itu.
     *
     * @return array<int, int>
     */
    public function approvalSteps(string $process): array
    {
        $steps = $this->approval_flows[$process]['steps'] ?? [];

        return array_values(array_filter(array_map('intval', (array) $steps)));
    }

    /** Penghapusan aset harus diajukan & disetujui dulu (diatur admin di Profil Perusahaan). */
    public function requiresDisposalApproval(): bool
    {
        return (bool) $this->disposal_requires_approval;
    }

    /**
     * Relasi ke user.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Paket yang berlaku hari ini.
     *
     * PENTING: filter status & tanggal harus berada di dalam closure ofMany()
     * agar ikut diterapkan pada subquery pemilihan baris. Dengan
     * ->where(...)->latestOfMany(), subquery memilih ID terbesar tanpa filter,
     * sehingga paket pending / paket antrean yang lebih baru membuat
     * hasilnya NULL (perusahaan dianggap expired).
     */
    public function activeSubscription(): HasOne
    {
        // priority: upgrade (1) menimpa paket regular (0) selama masa upgrade.
        return $this->hasOne(Subscription::class)->ofMany(
            ['priority' => 'max', 'id' => 'max'],
            function ($query) {
                $query->where('status', 'active')
                    ->whereDate('start_date', '<=', today())
                    ->whereDate('end_date', '>=', today());
            }
        );
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

}