<?php

namespace App\Services\Mobile;

use App\Models\Permission;
use App\Models\User;
use App\Services\Subscription\SubscriptionService;
use Carbon\Carbon;

/**
 * Bentuk data akun untuk aplikasi mobile (login, /me, /profile).
 * Satu tempat agar Flutter selalu menerima struktur yang sama.
 */
class AccountPresenter
{
    public function __construct(
        protected SubscriptionService $subscriptions
    ) {
    }

    public function present(User $user): array
    {
        $user->loadMissing(['role', 'company']);

        return [
            'user' => $this->user($user),
            'company' => $this->company($user),
            'permissions' => $this->permissions($user),
            'subscription' => $this->subscription($user),
            'features' => $this->features($user),
        ];
    }

    /**
     * Fitur paket & pengaturan perusahaan yang memengaruhi menu aplikasi.
     * Semua bawaan false; lihat docs/api/MOBILE_API.md bagian "Fitur Enterprise".
     */
    public function features(User $user): array
    {
        $companyId = (int) $user->company_id;
        $has = fn (string $code) => \App\Support\PlanFeatures::has($companyId, $code);
        $company = $user->company;

        return [
            // Kode fitur paket yang aktif (org_structure, approval_chain, maintenance_checklist, maintenance_confirmation).
            'plan_features' => array_values(array_filter(
                array_keys(\App\Support\PlanFeatures::CATALOG),
                fn ($code) => $has($code)
            )),
            // Aset baru wajib lewat Permintaan Aset.
            'asset_requires_approval' => (bool) $company?->requiresAssetApproval(),
            'asset_direct_max_price' => $company?->asset_direct_max_price !== null ? (float) $company->asset_direct_max_price : null,
            'disposal_requires_approval' => (bool) $company?->disposal_requires_approval,
            'maintenance_checklist' => $has(\App\Support\PlanFeatures::MAINTENANCE_CHECKLIST),
            // Pelapor diminta mengonfirmasi hasil perbaikan.
            'maintenance_confirmation' => $has(\App\Support\PlanFeatures::MAINTENANCE_CONFIRMATION)
                && (bool) $company?->maintenance_requires_confirmation,
            // Badge: jumlah yang menunggu user ini.
            'pending_approvals' => \App\Models\ApprovalStep::query()
                ->where('company_id', $companyId)->where('approver_id', $user->id)
                ->where('status', \App\Models\ApprovalStep::PENDING)->count(),
            'pending_confirmations' => $has(\App\Support\PlanFeatures::MAINTENANCE_CONFIRMATION)
                ? app(\App\Services\Maintenance\MaintenanceConfirmationService::class)->pendingCountFor($user)
                : 0,
            // BAST: menu Berita Acara & badge BAST yang menunggu konfirmasi user ini.
            'handover_document' => $has(\App\Support\PlanFeatures::HANDOVER_DOCUMENT),
            'pending_handovers' => $has(\App\Support\PlanFeatures::HANDOVER_DOCUMENT)
                ? app(\App\Services\Asset\HandoverService::class)->pendingCountFor($user)
                : 0,
        ];
    }

    public function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'nik' => $user->nik,
            'photo_url' => \App\Services\UserAvatar::url($user),
            'status' => (int) $user->status,
            'role' => $user->role?->role_name,
            'role_code' => $user->role?->role_code,
            'is_administrator' => $user->isAdministrator(),
            // Administrator Kantor Pusat (admin perusahaan: semua cabang, paket, role, profil perusahaan).
            'is_company_admin' => $user->isCompanyAdmin(),
            // Cabang user; NULL = melihat semua cabang (kantor pusat).
            'branch' => \App\Http\Controllers\Api\V1\Branch\BranchController::presentBranch($user->branch),
            'branch_restricted' => \App\Support\BranchAccess::isRestricted($user),
            // Cakupan data: all (holding) / entity (admin anak PT) / branch (cabang sendiri).
            'scope' => \App\Support\BranchAccess::scopeInfo($user),
            // Jabatan (Struktur organisasi, Enterprise); null bila fitur tidak aktif.
            'position' => $user->positionInfo(),
            'must_change_password' => (bool) $user->must_change_password,
            'email_verified' => $user->hasVerifiedEmail(),
            'last_login_at' => $user->last_login_at
                ? Carbon::parse($user->last_login_at)->toIso8601String()
                : null,
        ];
    }

    public function company(User $user): array
    {
        return [
            'id' => $user->company?->id,
            'name' => $user->company?->company_name,
            'code' => $user->company?->company_code,
            // null = belum ada logo (aplikasi menampilkan logo Vasetra).
            'logo_url' => \App\Services\CompanyBranding::logoUrl($user->company),
            'address' => $user->company?->address,
        ];
    }

    /**
     * Daftar kode permission user. Administrator = seluruh permission.
     * Flutter memakai ini untuk menampilkan/menyembunyikan menu & tombol.
     */
    public function permissions(User $user): array
    {
        $codes = $user->isAdministrator()
            ? Permission::query()->orderBy('permission_code')->pluck('permission_code')->all()
            : (!$user->role || (int) $user->role->status !== 1
                ? []
                : $user->role->permissions()->orderBy('permission_code')->pluck('permission_code')->all());

        // User cabang (termasuk Administrator cabang) tanpa izin tingkat perusahaan.
        if (!$user->isHeadOffice()) {
            $codes = array_values(array_diff($codes, User::COMPANY_PERMISSIONS));
        }

        return $codes;
    }

    /**
     * Ringkasan masa aktif langganan (tanpa harga / data pembayaran).
     */
    public function subscription(User $user): array
    {
        $companyId = (int) $user->company_id;
        $current = $this->subscriptions->current($companyId);
        $queued = $this->subscriptions->queued($companyId);

        // Masa aktif bersambung bila ada paket di antrean.
        $base = $current?->isUpgrade() ? $current->parent : $current;
        $activeUntil = $queued?->end_date ?? $base?->end_date ?? $current?->end_date;
        $activeUntil = $activeUntil ? Carbon::parse($activeUntil)->startOfDay() : null;

        return [
            'is_active' => $current !== null,
            'plan' => $current?->plan?->plan_name,
            'plan_code' => $current?->plan?->plan_code,
            'is_trial' => $this->subscriptions->isTrial($current),
            'is_upgrade' => (bool) $current?->isUpgrade(),
            'active_until' => $activeUntil?->toDateString(),
            'days_left' => $activeUntil
                ? (int) today()->diffInDays($activeUntil, false)
                : null,
            'queued_plan' => $queued?->plan?->plan_name,
        ];
    }
}
