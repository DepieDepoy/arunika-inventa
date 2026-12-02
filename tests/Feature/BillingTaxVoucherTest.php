<?php

namespace Tests\Feature;

use App\Models\BackofficeAdmin;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Billing\TaxSettings;
use App\Services\DokuService;
use App\Support\BranchAccess;
use App\Support\PlanFeatures;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pajak (PPN, diatur dari backoffice) & voucher (persen / nominal) saat membeli paket.
 */
class BillingTaxVoucherTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private User $admin;
    private Plan $plan;
    private array $payloads = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);
        config(['backoffice.two_factor_required' => false]);
        Cache::forget(TaxSettings::CACHE_KEY);
        PlanFeatures::flush();
        BranchAccess::flush();

        $code = 'TBV' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'PT ' . $code, 'company_code' => $code, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Subscription::create([
            'company_id' => $this->companyId, 'plan_id' => Plan::where('plan_code', 'FREE')->value('id'), 'kind' => 'regular',
            'billing_cycle' => 'trial', 'price' => 0, 'total_price' => 0, 'total_storage_bytes' => 524288000,
            'start_date' => today(), 'end_date' => today()->addDays(7), 'status' => 'active', 'payment_status' => 'paid',
        ]);

        $roleId = DB::table('roles')->insertGetId(['company_id' => $this->companyId, 'role_name' => 'Administrator', 'role_code' => 'administrator', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->admin = User::factory()->create([
            'company_id' => $this->companyId, 'role_id' => $roleId, 'branch_id' => BranchAccess::headOffice($this->companyId)->id,
            'nik' => (string) random_int(10000000, 99999999), 'phone' => '0812' . random_int(1000000, 9999999),
        ]);

        $this->plan = Plan::query()->where('plan_code', '!=', 'FREE')->where('status', 1)->orderBy('price_monthly')->first();
        $this->plan->forceFill(['price_monthly' => 500000, 'price_yearly' => 5000000])->save();

        $this->mock(DokuService::class, function ($mock) {
            $mock->shouldReceive('createPayment')->andReturnUsing(function (array $payload) {
                $this->payloads[] = $payload;

                return ['payment_url' => 'https://doku.test/pay/' . Str::random(6), 'expiry_time' => now()->addHour()];
            });
        });
    }

    private function buy(array $extra = [])
    {
        return $this->actingAs($this->admin)->post(route('subscription.renewdoku'), $extra + [
            'plan_id' => $this->plan->id, 'billing_cycle' => 'monthly', 'extra_storage_bytes' => 0,
        ]);
    }

    private function assertDokuMatches(PaymentTransaction $tx): void
    {
        $payload = end($this->payloads);
        $this->assertSame((int) $tx->gross_amount, $payload['order']['amount']);
        $sum = collect($payload['order']['line_items'])->sum(fn ($i) => $i['price'] * $i['quantity']);
        $this->assertSame($payload['order']['amount'], $sum, 'Line item DOKU harus berjumlah = amount');
    }

    public function test_default_ppn_11_percent_is_added(): void
    {
        $this->buy()->assertSessionHasNoErrors()->assertSessionHas('doku_checkout_url');

        $tx = PaymentTransaction::latest('id')->first();
        $this->assertSame(500000, (int) $tx->subtotal_amount);
        $this->assertSame(55000, (int) $tx->tax_amount);
        $this->assertSame('PPN', $tx->tax_name);
        $this->assertSame(555000, (int) $tx->gross_amount);
        $this->assertSame(500000, (int) $tx->subscription->total_price, 'Nilai paket disimpan sebelum pajak');
        $this->assertDokuMatches($tx);
        $this->assertSame('PPN 11%', collect(end($this->payloads)['order']['line_items'])->last()['name']);

        $this->actingAs($this->admin)->get(route('subscription.billing.print', $tx->id))
            ->assertOk()->assertSee('PPN 11%')->assertSee('Rp 55.000')->assertSee('Rp 555.000');
    }

    public function test_tax_rate_is_set_from_backoffice(): void
    {
        $staff = BackofficeAdmin::create([
            'name' => 'Super', 'email' => Str::random(8) . '@vasetra.test', 'password' => 'secret-Pass1', 'role' => BackofficeAdmin::ROLE_SUPER, 'is_active' => true,
        ]);

        $this->actingAs($staff, 'backoffice')->get(route('backoffice.settings.tax'))->assertOk()->assertSee('Pajak pembelian paket');
        $this->actingAs($staff, 'backoffice')->post(route('backoffice.settings.tax.update'), ['enabled' => 1, 'name' => 'PPN', 'rate' => 12])
            ->assertSessionHasNoErrors();

        $this->buy();
        $this->assertSame(560000, (int) PaymentTransaction::latest('id')->value('gross_amount'));

        // Nonaktif -> tanpa pajak.
        $this->actingAs($staff, 'backoffice')->post(route('backoffice.settings.tax.update'), ['name' => 'PPN', 'rate' => 12]);
        $this->buy(['billing_cycle' => 'yearly']);
        $tx = PaymentTransaction::latest('id')->first();
        $this->assertSame(5000000, (int) $tx->gross_amount);
        $this->assertSame(0, (int) $tx->tax_amount);
        $this->assertDokuMatches($tx);
    }

    public function test_percent_voucher_with_cap_then_tax(): void
    {
        Voucher::create(['code' => 'hemat10', 'name' => 'Hemat', 'type' => 'percent', 'value' => 10, 'max_discount' => 30000, 'per_company_limit' => 1, 'is_active' => true]);

        $this->buy(['voucher_code' => 'Hemat10'])->assertSessionHasNoErrors();

        $tx = PaymentTransaction::latest('id')->first();
        $this->assertSame('HEMAT10', $tx->voucher_code);
        $this->assertSame(30000, (int) $tx->voucher_discount);     // 10% = 50.000, dibatasi 30.000
        $this->assertSame(51700, (int) $tx->tax_amount);           // 11% x 470.000
        $this->assertSame(521700, (int) $tx->gross_amount);
        $this->assertSame(30000, (int) $tx->subscription->discount_amount);
        $this->assertDokuMatches($tx);

        // Pakai ulang link yang sama bila pilihan tidak berubah.
        $this->buy(['voucher_code' => 'HEMAT10']);
        $this->assertSame(1, PaymentTransaction::count());

        // Setelah lunas, voucher 1x per perusahaan tidak bisa dipakai lagi.
        $tx->forceFill(['transaction_status' => 'settlement'])->save();
        $this->buy(['voucher_code' => 'HEMAT10'])->assertSessionHasErrors('voucher_code');
    }

    public function test_fixed_voucher_and_rules(): void
    {
        Voucher::create(['code' => 'POTONG100', 'name' => 'Potong', 'type' => 'fixed', 'value' => 100000, 'is_active' => true, 'billing_cycle' => 'yearly']);
        Voucher::create(['code' => 'LEWAT', 'name' => 'Lewat', 'type' => 'fixed', 'value' => 1000, 'is_active' => true, 'ends_at' => now()->subDay()]);
        Voucher::create(['code' => 'LAINPAKET', 'name' => 'Lain', 'type' => 'fixed', 'value' => 1000, 'is_active' => true, 'plan_ids' => [999999]]);

        $this->buy(['voucher_code' => 'POTONG100'])->assertSessionHasErrors('voucher_code'); // hanya tahunan
        $this->buy(['voucher_code' => 'LEWAT'])->assertSessionHasErrors('voucher_code');
        $this->buy(['voucher_code' => 'LAINPAKET'])->assertSessionHasErrors('voucher_code');
        $this->buy(['voucher_code' => 'TIDAKADA'])->assertSessionHasErrors('voucher_code');
        $this->assertSame(0, PaymentTransaction::count());

        $this->buy(['voucher_code' => 'POTONG100', 'billing_cycle' => 'yearly'])->assertSessionHasNoErrors();
        $tx = PaymentTransaction::latest('id')->first();
        $this->assertSame(100000, (int) $tx->voucher_discount);
        $this->assertSame(4900000 + 539000, (int) $tx->gross_amount);
        $this->assertDokuMatches($tx);

        // Pratinjau di halaman langganan.
        $this->actingAs($this->admin)->postJson(route('subscription.voucher.check'), [
            'code' => 'potong100', 'purchase_type' => 'subscription', 'subtotal' => 5000000, 'plan_id' => $this->plan->id, 'billing_cycle' => 'yearly',
        ])->assertOk()->assertJson(['ok' => true, 'discount' => 100000, 'rule' => ['type' => 'fixed']]);

        $this->actingAs($this->admin)->postJson(route('subscription.voucher.check'), [
            'code' => 'LEWAT', 'purchase_type' => 'subscription', 'subtotal' => 5000000,
        ])->assertStatus(422)->assertJson(['ok' => false]);
    }

    public function test_subscription_page_shows_voucher_box_and_tax(): void
    {
        $this->actingAs($this->admin)->get(route('subscription.index'))
            ->assertOk()->assertSee('Termasuk PPN 11%')->assertDontSee('name="voucher_code"', false);

        Voucher::create(['code' => 'ADA', 'name' => 'Ada', 'type' => 'fixed', 'value' => 1000, 'is_active' => true]);

        $this->actingAs($this->admin)->get(route('subscription.index'))->assertOk()->assertSee('name="voucher_code"', false);
    }

    public function test_backoffice_voucher_crud(): void
    {
        $staff = BackofficeAdmin::create([
            'name' => 'Super', 'email' => Str::random(8) . '@vasetra.test', 'password' => 'secret-Pass1', 'role' => BackofficeAdmin::ROLE_SUPER, 'is_active' => true,
        ]);

        $this->actingAs($staff, 'backoffice')->get(route('backoffice.vouchers.index'))->assertOk()->assertSee('Voucher baru');

        $this->actingAs($staff, 'backoffice')->post(route('backoffice.vouchers.store'), [
            'code' => 'expo 26', 'name' => 'x', 'type' => 'fixed', 'value' => '100.000',
        ])->assertSessionHasErrors('code');

        $this->actingAs($staff, 'backoffice')->post(route('backoffice.vouchers.store'), [
            'code' => 'expo-26', 'name' => 'HR Expo', 'type' => 'fixed', 'value' => '100.000', 'min_purchase' => '1.000.000',
            'applies_to' => ['subscription', 'upgrade', 'addon'], 'per_company_limit' => 1,
        ])->assertSessionHasNoErrors();

        $v = Voucher::where('code', 'EXPO-26')->firstOrFail();
        $this->assertSame(100000, (int) $v->value);
        $this->assertSame(1000000, (int) $v->min_purchase);
        $this->assertNull($v->applies_to, 'Semua jenis dicentang = null (semua)');

        $this->actingAs($staff, 'backoffice')->post(route('backoffice.vouchers.update', $v), [
            'code' => 'EXPO-26', 'name' => 'HR Expo', 'type' => 'percent', 'value' => '12,5', 'max_discount' => '50.000', 'applies_to' => ['subscription'],
        ])->assertSessionHasNoErrors();
        $v->refresh();
        $this->assertSame('12.50', (string) $v->value);
        $this->assertSame(['subscription'], $v->applies_to);
        $this->assertSame('12,5% (maks. Rp50.000)', $v->label());

        $this->actingAs($staff, 'backoffice')->get(route('backoffice.vouchers.edit', $v))->assertOk()->assertSee('EXPO-26');
        $this->actingAs($staff, 'backoffice')->post(route('backoffice.vouchers.toggle', $v));
        $this->assertFalse($v->fresh()->is_active);

        // Sudah dipakai -> tidak bisa dihapus.
        PaymentTransaction::create(['company_id' => $this->companyId, 'plan_id' => $this->plan->id, 'order_id' => 'VST-X', 'plan_name' => 'X', 'billing_cycle' => 'monthly', 'package_price' => 1, 'voucher_id' => $v->id, 'gross_amount' => 1, 'transaction_status' => 'settlement']);
        $this->actingAs($staff, 'backoffice')->post(route('backoffice.vouchers.destroy', $v))->assertSessionHasErrors('voucher');
        $this->assertNotNull($v->fresh());
    }
}
