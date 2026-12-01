<?php

namespace Tests\Feature;

use App\Models\BackofficeAdmin;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\PlanFeatures;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Backoffice: centang fitur premium per paket & berikan paket gratis (akun internal).
 */
class BackofficePlanFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private BackofficeAdmin $staff;
    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
        config(['backoffice.two_factor_required' => false]);
        PlanFeatures::flush();

        $this->staff = BackofficeAdmin::create([
            'name' => 'Super', 'email' => Str::random(8) . '@vasetra.test', 'password' => 'secret-Pass1', 'role' => BackofficeAdmin::ROLE_SUPER, 'is_active' => true,
        ]);

        $code = 'TBP' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'PT ' . $code, 'company_code' => $code, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Subscription::create([
            'company_id' => $this->companyId, 'plan_id' => Plan::where('plan_code', 'FREE')->value('id'), 'kind' => 'regular',
            'billing_cycle' => 'trial', 'price' => 0, 'total_price' => 0, 'total_storage_bytes' => 524288000,
            'start_date' => today(), 'end_date' => today()->addDays(7), 'status' => 'active', 'payment_status' => 'paid',
        ]);
    }

    public function test_plan_features_are_ticked_in_backoffice(): void
    {
        $this->actingAs($this->staff, 'backoffice')->get(route('backoffice.plans.index'))
            ->assertOk()->assertSee('Struktur organisasi')->assertSee('Approval berjenjang');

        $payload = ['recommended_plan' => '', 'storage' => ['unit_mb' => 1024, 'price_monthly' => 0, 'price_yearly' => 0, 'max_units' => 10, 'is_active' => 0]];
        foreach (Plan::all() as $plan) {
            $payload['plans'][$plan->id] = [
                'plan_name' => $plan->plan_name, 'price_monthly' => (int) $plan->price_monthly, 'price_yearly' => (int) $plan->price_yearly,
                'max_users' => $plan->max_users, 'max_assets' => $plan->max_assets, 'max_branches' => $plan->max_branches,
                'storage_mb' => (int) round($plan->max_storage_bytes / 1048576), 'trial_days' => $plan->trial_days ?: null, 'status' => 1,
                'features_present' => 1,
                'features' => $plan->plan_code === 'PROFESSIONAL' ? ['org_structure'] : (array) $plan->features,
            ];
        }

        $this->actingAs($this->staff, 'backoffice')->post(route('backoffice.plans.update'), $payload)->assertSessionHasNoErrors();

        $this->assertSame(['org_structure'], Plan::where('plan_code', 'PROFESSIONAL')->first()->features);
        $this->assertEqualsCanonicalizing(['approval_chain', 'asset_group', 'handover_document', 'maintenance_checklist', 'maintenance_confirmation', 'multi_entity', 'org_structure', 'public_complaint'], Plan::where('plan_code', 'ENTERPRISE')->first()->features);
        $this->assertNull(Plan::where('plan_code', 'STARTER')->first()->features);
    }

    public function test_customer_users_search_and_export(): void
    {
        $roleId = DB::table('roles')->insertGetId(['company_id' => $this->companyId, 'role_name' => 'Karyawan', 'role_code' => 'karyawan', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['Andi Pratama', 'Budi Santoso', 'Citra Lestari'] as $i => $name) {
            \App\Models\User::factory()->create(['company_id' => $this->companyId, 'role_id' => $roleId, 'name' => $name, 'nik' => 'N' . $i, 'phone' => '0812000000' . $i]);
        }

        $this->actingAs($this->staff, 'backoffice')->get(route('backoffice.customers.show', ['company' => $this->companyId, 'user_q' => 'budi']))
            ->assertOk()->assertSee('Budi Santoso')->assertDontSee('Citra Lestari')->assertSee('Export Excel');

        $response = $this->actingAs($this->staff, 'backoffice')->get(route('backoffice.customers.users.export', ['company' => $this->companyId]));
        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
    }

    public function test_grant_and_revoke_complimentary_plan(): void
    {
        $this->assertFalse(PlanFeatures::has($this->companyId, PlanFeatures::ORG_STRUCTURE));

        $this->actingAs($this->staff, 'backoffice')->get(route('backoffice.customers.show', $this->companyId))->assertOk()->assertSee('Berikan paket');

        $this->actingAs($this->staff, 'backoffice')->post(route('backoffice.customers.grant-plan', $this->companyId), [
            'plan_id' => Plan::where('plan_code', 'ENTERPRISE')->value('id'), 'days' => 90, 'note' => 'Akun testing tim',
        ])->assertSessionHas('success');

        PlanFeatures::flush();
        $this->assertTrue(PlanFeatures::has($this->companyId, PlanFeatures::ORG_STRUCTURE));
        $this->assertTrue(PlanFeatures::has($this->companyId, PlanFeatures::APPROVAL_CHAIN));
        // Tetap dihitung "Trial" (bukan pendapatan).
        $this->actingAs($this->staff, 'backoffice')->get(route('backoffice.customers.show', $this->companyId))->assertOk()->assertSee('Gratis (internal)');

        $this->actingAs($this->staff, 'backoffice')->post(route('backoffice.customers.revoke-plan', $this->companyId))->assertSessionHas('success');
        PlanFeatures::flush();
        $this->assertFalse(PlanFeatures::has($this->companyId, PlanFeatures::ORG_STRUCTURE));
    }
}
