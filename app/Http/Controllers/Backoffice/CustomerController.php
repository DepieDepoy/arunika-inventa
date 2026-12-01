<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsHit;
use App\Models\Company;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Backoffice\BackofficeAudit;
use App\Services\Backoffice\CustomerDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Dashboard bisnis & daftar pelanggan (perusahaan) Vasetra. Khusus Super Admin.
 */
class CustomerController extends Controller
{
    public function __construct(protected CustomerDirectory $directory)
    {
    }

    /**
     * Ringkasan bisnis: jumlah PT, status langganan, MRR, pemakaian.
     */
    public function dashboard(): View
    {
        // Semua angka & daftar dihitung di database; hanya baris yang tampil yang dimuat.
        $visitors30 = AnalyticsHit::query()
            ->where('event', AnalyticsHit::PAGE_VIEW)
            ->where('created_at', '>=', today()->subDays(29))
            ->distinct()
            ->count('visitor_id');

        return view('backoffice.customers.dashboard', [
            'summary' => $this->directory->summary(),
            'monthly' => $this->directory->monthlySignups(),
            'planMix' => $this->directory->planMix(),
            'expiring' => $this->directory->expiring(),
            'recent' => $this->directory->recent(),
            'topAssets' => $this->directory->topAssets(),
            'storageAlerts' => $this->directory->storageAlerts(),
            'visitors30' => $visitors30,
            'signups30' => \App\Models\Company::query()->where('created_at', '>=', today()->subDays(29))->count(),
        ]);
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $status = (string) $request->query('status');
        $plan = (string) $request->query('plan');
        $sort = (string) $request->query('sort', 'newest');

        // Filter, pencarian, urutan & paging di database (server side).
        $counts = $this->directory->statusCounts();

        $query = $this->directory->withCounts($this->directory->query());

        if ($q !== '') {
            $this->directory->search($query, $q);
        }

        if (array_key_exists($status, CustomerDirectory::STATUS)) {
            $this->directory->whereStatus($query, $status);
        }

        if ($plan !== '') {
            $query->where('ap.plan_name', $plan);
        }

        $paginator = $this->directory->sort($query, $sort)
            ->paginate(20)
            ->withQueryString();

        $this->directory->decorateMany($paginator->getCollection());

        // Admin utama tiap perusahaan (user pertama).
        $owners = User::query()
            ->whereIn('company_id', $paginator->getCollection()->pluck('id'))
            ->orderBy('id')
            ->get(['id', 'company_id', 'name', 'email', 'phone'])
            ->unique('company_id')
            ->keyBy('company_id');

        return view('backoffice.customers.index', [
            'companies' => $paginator,
            'owners' => $owners,
            'counts' => $counts,
            'total' => (int) $counts->sum(),
            'plans' => Plan::query()->orderBy('id')->pluck('plan_name'),
            'statuses' => CustomerDirectory::STATUS,
        ]);
    }

    public function show(Company $company): View
    {
        $company = $this->directory->find($company->id) ?? $this->directory->decorate($company);

        // Server side: hanya 15 baris per halaman yang diambil dari database.
        $userSearch = mb_substr(trim((string) request()->query('user_q', '')), 0, 100);
        $users = $this->usersQuery($company, $userSearch)
            ->with('role:id,role_name,role_code')
            ->orderBy('id')
            ->paginate(15, ['id', 'company_id', 'role_id', 'name', 'nik', 'email', 'phone', 'status', 'email_verified_at', 'last_login_at', 'last_login_ip', 'created_at'], 'users_page')
            ->withQueryString()
            ->fragment('users');

        $subscriptions = Subscription::query()
            ->where('company_id', $company->id)
            ->with('plan:id,plan_name,plan_code')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $payments = PaymentTransaction::query()
            ->where('company_id', $company->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'order_id', 'purchase_type', 'plan_name', 'billing_cycle', 'gross_amount', 'transaction_status', 'payment_type', 'created_at', 'settlement_time']);

        $activity = [
            'maintenance_requests' => DB::table('maintenance_requests')->where('company_id', $company->id)->count(),
            'maintenance_open' => DB::table('maintenance_requests')->where('company_id', $company->id)->whereNotIn('status', ['completed', 'cancelled', 'rejected'])->count(),
            'maintenances' => DB::table('maintenances')->where('company_id', $company->id)->count(),
            'categories' => DB::table('categories')->where('company_id', $company->id)->count(),
            'assets_value' => (float) DB::table('assets')->where('company_id', $company->id)->sum('purchase_price'),
            'audit_30d' => DB::table('audit_logs')->where('company_id', $company->id)->where('created_at', '>=', now()->subDays(30))->count(),
        ];

        $signup = AnalyticsHit::query()->where('event', AnalyticsHit::SIGNUP)->where('company_id', $company->id)->first();

        return view('backoffice.customers.show', compact('company', 'users', 'userSearch', 'subscriptions', 'payments', 'activity', 'signup'));
    }

    /** Export seluruh user perusahaan (mengikuti pencarian bila ada). */
    public function exportUsers(Request $request, Company $company): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $search = mb_substr(trim((string) $request->query('user_q', '')), 0, 100);
        $rows = $this->usersQuery($company, $search)
            ->with(['role:id,role_name', 'branch:id,branch_name'])
            ->orderBy('name')
            ->limit(50000)
            ->get(['id', 'company_id', 'role_id', 'branch_id', 'name', 'nik', 'email', 'phone', 'status', 'email_verified_at', 'last_login_at', 'created_at']);

        $excel = new \App\Services\Reports\SpreadsheetExporter('Vasetra Backoffice', auth('backoffice')->user()?->name);
        $excel->table('User', 'User ' . $company->company_name, [
            ['key' => 'name', 'label' => 'Nama', 'width' => 26],
            ['key' => 'nik', 'label' => 'NIK', 'width' => 16],
            ['key' => 'email', 'label' => 'Email', 'width' => 30],
            ['key' => 'phone', 'label' => 'No. HP', 'width' => 16],
            ['label' => 'Role', 'width' => 18, 'value' => fn ($u) => $u->role?->role_name],
            ['label' => 'Cabang', 'width' => 20, 'value' => fn ($u) => $u->branch?->branch_name ?? 'Kantor Pusat'],
            ['label' => 'Status', 'width' => 16, 'value' => fn ($u) => (int) $u->status !== 1 ? 'Nonaktif' : ($u->email_verified_at ? 'Aktif' : 'Belum verifikasi')],
            ['label' => 'Login terakhir', 'type' => 'datetime', 'width' => 18, 'value' => fn ($u) => $u->last_login_at],
            ['label' => 'Terdaftar', 'type' => 'datetime', 'width' => 18, 'value' => fn ($u) => $u->created_at],
        ], $rows, ($search !== '' ? 'Pencarian "' . $search . '" · ' : '') . $rows->count() . ' user');

        BackofficeAudit::log('customer.users_exported', "Export user {$company->company_name}: {$rows->count()} baris");

        return $excel->download('Vasetra-User-' . \Illuminate\Support\Str::slug($company->company_code ?: $company->company_name) . '-' . now()->format('Ymd-His'));
    }

    protected function usersQuery(Company $company, string $search): \Illuminate\Database\Eloquent\Builder
    {
        return User::query()
            ->where('company_id', $company->id)
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)->orWhere('nik', 'like', $like));
            });
    }

    /**
     * Perpanjang masa trial (mis. calon pelanggan butuh waktu evaluasi lebih lama).
     */
    public function extendTrial(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:30'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $trial = Subscription::query()
            ->where('company_id', $company->id)
            ->where('billing_cycle', 'trial')
            ->orderByDesc('id')
            ->first();

        if (!$trial) {
            return back()->withErrors(['days' => 'Perusahaan ini tidak punya langganan trial.']);
        }

        // Jangan perpanjang trial bila sudah ada paket berbayar yang berjalan.
        $current = $company->activeSubscription()->with('plan')->first();
        if ($current && $current->id !== $trial->id) {
            return back()->withErrors(['days' => 'Perusahaan sudah memakai paket berbayar; trial tidak perlu diperpanjang.']);
        }

        $old = ['end_date' => $trial->end_date?->toDateString(), 'status' => $trial->status];
        $base = $trial->end_date && $trial->end_date->gte(today()) ? $trial->end_date : today();
        $newEnd = $base->copy()->addDays((int) $data['days']);

        DB::transaction(function () use ($trial, $company, $newEnd) {
            $trial->forceFill(['end_date' => $newEnd, 'status' => 'active'])->save();
            $company->forceFill(['expired_at' => $newEnd, 'subscription_status' => 'active'])->save();
        });

        BackofficeAudit::log(
            'customer.trial_extended',
            "Perpanjang trial {$company->company_name} +{$data['days']} hari s/d {$newEnd->format('d M Y')}" . ($data['note'] ? " ({$data['note']})" : ''),
            $old,
            ['end_date' => $newEnd->toDateString(), 'status' => 'active']
        );

        return back()->with('success', "Trial diperpanjang sampai {$newEnd->locale('id')->translatedFormat('d M Y')}.");
    }

    /**
     * Tangguhkan / aktifkan kembali perusahaan.
     */
    public function toggleStatus(Request $request, Company $company): RedirectResponse
    {
        $suspend = (int) $company->status === 1;

        $data = $request->validate([
            'reason' => [$suspend ? 'required' : 'nullable', 'string', 'max:200'],
        ], ['reason.required' => 'Alasan penangguhan wajib diisi.']);

        $company->forceFill(['status' => $suspend ? 0 : 1])->save();

        if ($suspend) {
            // Keluarkan semua sesi aplikasi mobile perusahaan ini.
            DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->whereIn('tokenable_id', User::query()->where('company_id', $company->id)->pluck('id'))
                ->delete();
        }

        BackofficeAudit::log(
            $suspend ? 'customer.suspended' : 'customer.activated',
            ($suspend ? 'Menangguhkan ' : 'Mengaktifkan kembali ') . $company->company_name . (!empty($data['reason']) ? ': ' . $data['reason'] : ''),
            ['status' => $suspend ? 1 : 0],
            ['status' => $suspend ? 0 : 1]
        );

        return back()->with('success', $suspend
            ? "{$company->company_name} ditangguhkan. Semua user tidak bisa login sampai diaktifkan kembali."
            : "{$company->company_name} aktif kembali.");
    }

    /**
     * Berikan paket tanpa pembayaran (akun internal Vasetra untuk pengujian / demo,
     * atau kompensasi). Tidak dihitung sebagai pendapatan; status pelanggan tetap "Trial".
     * Selama berlaku, paket ini menimpa paket lain (priority 1).
     */
    public function grantPlan(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'days' => ['required', 'integer', 'min:1', 'max:366'],
            'note' => ['required', 'string', 'min:3', 'max:200'],
        ], ['note.required' => 'Catatan wajib diisi (mis. akun testing internal).']);

        $plan = Plan::query()->findOrFail($data['plan_id']);
        $end = today()->addDays((int) $data['days'] - 1);

        DB::transaction(function () use ($company, $plan, $end) {
            // Paket gratis sebelumnya yang masih berjalan diakhiri.
            Subscription::query()->where('company_id', $company->id)->where('billing_cycle', 'complimentary')
                ->where('status', 'active')->update(['status' => 'cancelled', 'updated_at' => now()]);

            Subscription::create([
                'company_id' => $company->id,
                'plan_id' => $plan->id,
                'kind' => 'regular',
                'priority' => 1,
                'billing_cycle' => 'complimentary',
                'price' => 0,
                'discount_amount' => 0,
                'total_price' => 0,
                'base_storage_bytes' => (int) $plan->max_storage_bytes,
                'storage_addon_bytes' => 0,
                'total_storage_bytes' => (int) $plan->max_storage_bytes,
                'start_date' => today(),
                'end_date' => $end,
                'status' => 'active',
                'payment_status' => 'paid',
            ]);

            $expired = $company->expired_at ? \Illuminate\Support\Carbon::parse($company->expired_at) : null;
            $company->forceFill([
                'subscription_status' => 'active',
                'expired_at' => $expired && $expired->gt($end) ? $expired : $end,
            ])->save();
        });

        \App\Support\PlanFeatures::flush();

        BackofficeAudit::log(
            'customer.plan_granted',
            "Memberikan paket {$plan->plan_name} gratis ke {$company->company_name} s/d {$end->format('d M Y')}: {$data['note']}",
            null,
            ['plan' => $plan->plan_code, 'end_date' => $end->toDateString(), 'note' => $data['note']]
        );

        return back()->with('success', "Paket {$plan->plan_name} aktif untuk {$company->company_name} sampai {$end->locale('id')->translatedFormat('d M Y')} (tanpa tagihan).");
    }

    public function revokePlan(Company $company): RedirectResponse
    {
        $count = Subscription::query()->where('company_id', $company->id)->where('billing_cycle', 'complimentary')
            ->where('status', 'active')->update(['status' => 'cancelled', 'updated_at' => now()]);

        if (!$count) {
            return back()->withErrors(['plan_id' => 'Tidak ada paket gratis yang sedang berjalan.']);
        }

        \App\Support\PlanFeatures::flush();
        BackofficeAudit::log('customer.plan_revoked', "Menghentikan paket gratis {$company->company_name}");

        return back()->with('success', 'Paket gratis dihentikan. Perusahaan kembali ke paket sebelumnya (bila masih berlaku).');
    }

    public function refreshStorage(Company $company): RedirectResponse
    {
        $this->directory->storageUsed($company->id, true);

        return back()->with('success', 'Pemakaian storage dihitung ulang.');
    }
}
