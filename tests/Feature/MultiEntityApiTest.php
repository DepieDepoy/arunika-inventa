<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\BranchAccess;
use App\Support\PlanFeatures;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * API mobile Multi-PT: cakupan user (/me), daftar PT (/branches) & filter entity_id / branch_id.
 *
 *   Holding (Kantor Pusat)         1 aset
 *   ├── PT B – Pusat (induk PT)    2 aset
 *   │   ├── PT B – Depok           3 aset
 *   │   └── PT B – Medan           1 aset
 *   └── PT C – Pusat (induk PT)    2 aset
 *       └── PT C – Bandung         4 aset
 */
class MultiEntityApiTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private int $categoryId;
    private array $b = [];
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);
        PlanFeatures::flush();
        BranchAccess::flush();

        $code = 'TMA' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'Holding ' . $code, 'company_code' => $code, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Subscription::create([
            'company_id' => $this->companyId, 'plan_id' => Plan::where('plan_code', 'ENTERPRISE')->value('id'), 'kind' => 'regular',
            'billing_cycle' => 'monthly', 'price' => 0, 'total_price' => 0, 'total_storage_bytes' => 1073741824,
            'start_date' => today()->subDay(), 'end_date' => today()->addMonth(), 'status' => 'active', 'payment_status' => 'paid',
        ]);
        PlanFeatures::flush();
        $this->categoryId = DB::table('categories')->insertGetId(['company_id' => $this->companyId, 'category_name' => 'Elektronik', 'category_code' => 'CT-1', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->b['ho'] = BranchAccess::headOffice($this->companyId)->id;
        $this->b['ptb'] = $this->branch('PT B – Pusat', ['is_entity' => true, 'legal_name' => 'PT Boga Rasa']);
        $this->b['depok'] = $this->branch('PT B – Depok', ['parent_id' => $this->b['ptb']]);
        $this->b['medan'] = $this->branch('PT B – Medan', ['parent_id' => $this->b['ptb']]);
        $this->b['ptc'] = $this->branch('PT C – Pusat', ['is_entity' => true, 'legal_name' => 'PT Cahaya']);
        $this->b['bandung'] = $this->branch('PT C – Bandung', ['parent_id' => $this->b['ptc']]);

        $admin = $this->role('Administrator', 'administrator', []);
        $staff = $this->role('Karyawan', 'karyawan', ['asset.my', 'maintenance.create']);
        $manager = $this->role('Manager', 'manager', ['asset.my', 'report.view']);

        $this->u['holding'] = $this->user($admin, 'ho');
        $this->u['ptb'] = $this->user($admin, 'ptb');
        $this->u['depok'] = $this->user($admin, 'depok');
        $this->u['staff'] = $this->user($staff, 'medan');
        $this->u['manager'] = $this->user($manager, 'medan');

        foreach (['ho' => 1, 'ptb' => 2, 'depok' => 3, 'medan' => 1, 'ptc' => 2, 'bandung' => 4] as $key => $n) {
            for ($i = 0; $i < $n; $i++) {
                DB::table('assets')->insert([
                    'company_id' => $this->companyId, 'branch_id' => $this->b[$key], 'category_id' => $this->categoryId,
                    'asset_code' => 'AST-' . Str::upper(Str::random(8)), 'asset_name' => 'Aset ' . $key, 'asset_condition' => 'new', 'status' => 1,
                    'purchase_price' => 1000000, 'qr_token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function branch(string $name, array $extra = []): int
    {
        return Branch::create($extra + ['company_id' => $this->companyId, 'branch_code' => 'CB-' . random_int(1000, 9999), 'branch_name' => $name, 'status' => 1])->id;
    }

    private function role(string $name, string $code, array $permissions): int
    {
        $id = DB::table('roles')->insertGetId(['company_id' => $this->companyId, 'role_name' => $name, 'role_code' => $code, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('permissions')->whereIn('permission_code', $permissions)->pluck('id') as $pid) {
            DB::table('role_permissions')->insert(['role_id' => $id, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function user(int $roleId, string $branch): User
    {
        return User::factory()->create([
            'company_id' => $this->companyId, 'role_id' => $roleId, 'branch_id' => $this->b[$branch],
            'nik' => (string) random_int(10000000, 99999999), 'phone' => '0812' . random_int(1000000, 9999999),
        ]);
    }

    private function as(string $who): User
    {
        BranchAccess::flush();
        Sanctum::actingAs($this->u[$who]);

        return $this->u[$who];
    }

    private function assetTotal(string $query = ''): int
    {
        return (int) $this->getJson('/api/v1/assets' . $query)->assertOk()->json('data.summary.total');
    }

    public function test_me_reports_scope_level(): void
    {
        $this->as('holding');
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.user.scope.level', 'all')
            ->assertJsonPath('data.user.scope.branch_ids', null);

        $this->as('ptb');
        $scope = $this->getJson('/api/v1/me')->assertOk()->json('data.user.scope');
        $this->assertSame('entity', $scope['level']);
        $this->assertSame($this->b['ptb'], $scope['entity_id']);
        $this->assertSame('PT Boga Rasa', $scope['entity_name']);
        $this->assertEqualsCanonicalizing([$this->b['ptb'], $this->b['depok'], $this->b['medan']], $scope['branch_ids']);

        $this->as('depok');
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.user.scope.level', 'branch')
            ->assertJsonPath('data.user.scope.entity_name', 'PT Boga Rasa')
            ->assertJsonPath('data.user.scope.branch_ids', [$this->b['depok']]);
    }

    public function test_branches_lists_entities_within_scope(): void
    {
        $this->as('holding');
        $res = $this->getJson('/api/v1/branches')->assertOk();
        $entities = collect($res->json('data.entities'));
        $this->assertSame([$this->b['ho'], $this->b['ptb'], $this->b['ptc']], $entities->pluck('id')->all());
        $this->assertSame([$this->b['ho']], $entities->firstWhere('id', $this->b['ho'])['branch_ids']);
        $this->assertEqualsCanonicalizing([$this->b['ptc'], $this->b['bandung']], $entities->firstWhere('id', $this->b['ptc'])['branch_ids']);

        // Admin PT B: daftar cabang tetap lengkap (tujuan mutasi), tapi hanya PT B yang in_scope.
        $this->as('ptb');
        $res = $this->getJson('/api/v1/branches')->assertOk();
        $this->assertSame([$this->b['ptb']], collect($res->json('data.entities'))->pluck('id')->all());
        $inScope = collect($res->json('data.branches'))->where('in_scope', true)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$this->b['ptb'], $this->b['depok'], $this->b['medan']], $inScope);
        $this->assertSame($this->b['ptb'], collect($res->json('data.branches'))->firstWhere('id', $this->b['medan'])['entity_id']);

        // User cabang: tidak ada pilihan PT.
        $this->as('depok');
        $this->assertSame([], $this->getJson('/api/v1/branches')->json('data.entities'));
    }

    public function test_entity_and_branch_filters_stay_within_scope(): void
    {
        $this->as('holding');
        $this->assertSame(13, $this->assetTotal());
        $this->assertSame(6, $this->assetTotal('?entity_id=' . $this->b['ptc']));
        $this->assertSame(1, $this->assetTotal('?entity_id=' . $this->b['ho']));
        $this->assertSame(3, $this->assetTotal('?branch_id=' . $this->b['depok']));

        $this->as('ptb');
        $this->assertSame(6, $this->assetTotal());
        $this->assertSame(1, $this->assetTotal('?branch_id=' . $this->b['medan']));
        // Di luar cakupan: diabaikan, tetap hanya PT B.
        $this->assertSame(6, $this->assetTotal('?entity_id=' . $this->b['ptc']));
        $this->assertSame(6, $this->assetTotal('?branch_id=' . $this->b['bandung']));

        // Laporan & Beranda mengikuti filter yang sama.
        $this->as('holding');
        $this->getJson('/api/v1/reports?entity_id=' . $this->b['ptb'])->assertOk()
            ->assertJsonPath('data.report.kpi.total_assets', 6)
            ->assertJsonPath('data.entity_id', $this->b['ptb']);
        $this->getJson('/api/v1/dashboard?entity_id=' . $this->b['ptc'])->assertOk()->assertJsonPath('data.kpi.total_assets', 6);
        $this->assertNotEmpty($this->getJson('/api/v1/reports')->json('data.branches.0.entity_name'));

        $this->as('ptb');
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.kpi.total_assets', 6);
        $this->getJson('/api/v1/dashboard?branch_id=' . $this->b['depok'])->assertOk()->assertJsonPath('data.kpi.total_assets', 3);
    }

    public function test_dashboard_company_stats_follow_report_permission(): void
    {
        $this->as('staff');
        $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.company_stats', false)
            ->assertJsonPath('data.kpi.asset_value', 0)
            ->assertJsonPath('data.trend', []);

        $this->as('manager');
        $res = $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.company_stats', true);
        $this->assertEquals(1000000, $res->json('data.kpi.asset_value'));
        $this->assertCount(12, $res->json('data.trend'));
    }

    public function test_position_shown_with_org_structure(): void
    {
        $level = DB::table('job_levels')->insertGetId(['company_id' => $this->companyId, 'name' => 'Manager', 'rank' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->u['manager']->update(['job_title' => 'Manager Operasional', 'job_level_id' => $level, 'superior_id' => $this->u['ptb']->id]);

        $this->as('manager');
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.user.position.job_title', 'Manager Operasional')
            ->assertJsonPath('data.user.position.job_level', 'Manager')
            ->assertJsonPath('data.user.position.superior', $this->u['ptb']->name);

        $this->actingAs($this->u['manager']);
        $this->get(route('profile.index'))->assertOk()->assertSee('Manager Operasional');
    }

    public function test_asset_request_notification_opens_asset_request_screen(): void
    {
        $user = $this->as('depok');
        $user->notify(new \App\Notifications\GlobalNotification(type: 'asset_request', title: 'T', message: 'M', url: '/dashboard/asset-requests', extra: ['request_id' => 77]));
        $user->notify(new \App\Notifications\GlobalNotification(type: 'asset_disposal_request', title: 'T', message: 'M', url: '/dashboard/approvals', extra: ['request_id' => 5]));

        $targets = collect($this->getJson('/api/v1/notifications')->assertOk()->json('data.notifications'))->pluck('target', 'type');
        $this->assertSame(['screen' => 'asset_request', 'id' => 77], $targets['asset_request']);
        $this->assertSame(['screen' => 'approvals', 'id' => null], $targets['asset_disposal_request']);
    }

    /** Maintenance otomatis: teknisi cabang sendiri → teknisi PT induk → Kantor Pusat; bisa juga "sendiri". */
    public function test_service_branch_falls_back_to_parent_entity_and_allows_self(): void
    {
        $map = function () {
            BranchAccess::flush();

            return BranchAccess::serviceMap($this->companyId);
        };

        // Belum ada teknisi sama sekali -> Kantor Pusat.
        $this->assertSame($this->b['ho'], $map()[$this->b['depok']]);

        // Teknisi di PT B -> cabang PT B dilayani PT B, PT C tetap ke Kantor Pusat.
        $tech = $this->role('Teknisi', 'teknisi', ['maintenance.view', 'maintenance.edit']);
        $this->user($tech, 'ptb');
        $this->assertSame($this->b['ptb'], $map()[$this->b['depok']]);
        $this->assertSame($this->b['ptb'], $map()[$this->b['ptb']]);
        $this->assertSame($this->b['ho'], $map()[$this->b['bandung']]);
        $this->assertSame($this->b['ho'], $map()[$this->b['ho']]);

        // "Teknisi cabang / PT ini sendiri" (form web & API) walau belum ada teknisi.
        $service = app(\App\Services\Branch\BranchService::class);
        $service->update($this->u['holding'], Branch::find($this->b['ptc']), ['branch_name' => 'PT C – Pusat', 'service_branch_id' => 'self']);
        $this->assertSame($this->b['ptc'], (int) Branch::find($this->b['ptc'])->service_branch_id);
        $this->assertSame($this->b['ptc'], $map()[$this->b['ptc']]);

        $service->update($this->u['holding'], Branch::find($this->b['medan']), ['branch_name' => 'PT B – Medan', 'service_branch_id' => (string) $this->b['medan']]);
        $this->assertSame($this->b['medan'], $map()[$this->b['medan']]);

        Plan::where('plan_code', 'ENTERPRISE')->update(['max_branches' => null]);
        $this->actingAs($this->u['holding']);
        $new = $service->create($this->u['holding'], ['branch_name' => 'PT C – Bogor', 'parent_id' => $this->b['ptc'], 'service_branch_id' => 'self']);
        $this->assertSame($new->id, (int) $new->fresh()->service_branch_id);

        $this->as('holding');
        $this->putJson('/api/v1/branches/' . $this->b['bandung'], ['branch_name' => 'PT C – Bandung', 'service_branch_id' => 'self'])->assertOk();
        $this->assertSame($this->b['bandung'], (int) Branch::find($this->b['bandung'])->service_branch_id);
    }
}
