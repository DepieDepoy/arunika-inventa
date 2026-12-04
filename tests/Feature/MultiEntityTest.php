<?php

namespace Tests\Feature;

use App\Models\Asset;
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
 * Multi-PT (fitur Enterprise `multi_entity`):
 *
 *   Holding (Kantor Pusat)
 *   ├── PT B – Pusat (kantor induk PT)
 *   │   ├── PT B – Depok
 *   │   └── PT B – Medan
 *   └── PT C – Pusat (kantor induk PT)
 *       └── PT C – Bandung
 */
class MultiEntityTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private int $categoryId;
    private int $adminRole;
    private int $staffRole;
    private array $b = [];
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);
        PlanFeatures::flush();
        BranchAccess::flush();

        $code = 'TME' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'Holding ' . $code, 'company_code' => $code, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->subscribe('ENTERPRISE');
        $this->categoryId = DB::table('categories')->insertGetId(['company_id' => $this->companyId, 'category_name' => 'Elektronik', 'category_code' => 'CT-1', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $ho = BranchAccess::headOffice($this->companyId);
        $this->b['ho'] = $ho->id;
        $this->b['ptb'] = $this->branch('PT B – Pusat', ['is_entity' => true, 'legal_name' => 'PT Boga Rasa']);
        $this->b['depok'] = $this->branch('PT B – Depok', ['parent_id' => $this->b['ptb']]);
        $this->b['medan'] = $this->branch('PT B – Medan', ['parent_id' => $this->b['ptb']]);
        $this->b['ptc'] = $this->branch('PT C – Pusat', ['is_entity' => true, 'legal_name' => 'PT Cahaya']);
        $this->b['bandung'] = $this->branch('PT C – Bandung', ['parent_id' => $this->b['ptc']]);

        $this->adminRole = $this->role('Administrator', 'administrator', []);
        $this->staffRole = $this->role('Karyawan', 'karyawan', ['asset.my', 'maintenance.create', 'report.view']);

        $this->u['holding'] = $this->user($this->adminRole, 'ho', 'Admin Holding');
        $this->u['ptb'] = $this->user($this->adminRole, 'ptb', 'Admin PT B');
        $this->u['depok'] = $this->user($this->adminRole, 'depok', 'Admin Depok');
        $this->u['ptbStaff'] = $this->user($this->staffRole, 'ptb', 'Staf PT B');
        $this->u['ptc'] = $this->user($this->adminRole, 'ptc', 'Admin PT C');
        $this->u['bandung'] = $this->user($this->staffRole, 'bandung', 'Staf Bandung');

        foreach (['ho' => 1, 'ptb' => 2, 'depok' => 3, 'medan' => 1, 'ptc' => 2, 'bandung' => 4] as $key => $n) {
            for ($i = 0; $i < $n; $i++) {
                $this->asset($key);
            }
        }
    }

    private function subscribe(string $planCode): void
    {
        Subscription::query()->where('company_id', $this->companyId)->delete();
        Subscription::create([
            'company_id' => $this->companyId, 'plan_id' => Plan::where('plan_code', $planCode)->value('id'), 'kind' => 'regular',
            'billing_cycle' => 'monthly', 'price' => 0, 'total_price' => 0, 'total_storage_bytes' => 1073741824,
            'start_date' => today()->subDay(), 'end_date' => today()->addMonth(), 'status' => 'active', 'payment_status' => 'paid',
        ]);
        PlanFeatures::flush();
        BranchAccess::flush();
    }

    private function branch(string $name, array $extra = []): int
    {
        return Branch::create($extra + [
            'company_id' => $this->companyId, 'branch_code' => 'CB-' . random_int(1000, 9999), 'branch_name' => $name, 'status' => 1,
        ])->id;
    }

    private function role(string $name, string $code, array $permissions): int
    {
        $id = DB::table('roles')->insertGetId(['company_id' => $this->companyId, 'role_name' => $name, 'role_code' => $code, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('permissions')->whereIn('permission_code', $permissions)->pluck('id') as $pid) {
            DB::table('role_permissions')->insert(['role_id' => $id, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function user(int $roleId, string $branch, string $name): User
    {
        return User::factory()->create([
            'company_id' => $this->companyId, 'role_id' => $roleId, 'branch_id' => $this->b[$branch], 'name' => $name,
            'nik' => (string) random_int(10000000, 99999999), 'phone' => '0812' . random_int(1000000, 9999999),
        ]);
    }

    private function asset(string $branch): void
    {
        DB::table('assets')->insert([
            'company_id' => $this->companyId, 'branch_id' => $this->b[$branch], 'category_id' => $this->categoryId,
            'asset_code' => 'AST-' . Str::upper(Str::random(8)), 'asset_name' => 'Aset ' . $branch, 'asset_condition' => 'new', 'status' => 1,
            'purchase_price' => 1000000, 'qr_token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function as(string $who): User
    {
        BranchAccess::flush();
        $this->actingAs($this->u[$who]);

        return $this->u[$who];
    }

    public function test_scope_per_role(): void
    {
        $this->assertNull(BranchAccess::restrictedBranchIds($this->u['holding']));
        $this->assertEqualsCanonicalizing([$this->b['ptb'], $this->b['depok'], $this->b['medan']], BranchAccess::restrictedBranchIds($this->u['ptb']));
        $this->assertSame([$this->b['depok']], BranchAccess::restrictedBranchIds($this->u['depok']));
        // Staf (bukan Administrator) di kantor induk PT tetap hanya cabangnya.
        $this->assertSame([$this->b['ptb']], BranchAccess::restrictedBranchIds($this->u['ptbStaff']));
        $this->assertSame('PT Boga Rasa', Branch::find($this->b['medan'])->entityName());

        // Cabang biasa tanpa induk = milik holding (bukan "PT: nama cabang itu sendiri").
        $surabaya = $this->branch('Surabaya');
        $holdingName = (string) DB::table('companies')->where('id', $this->companyId)->value('company_name');
        $this->assertSame($holdingName, Branch::find($surabaya)->entityName());

        // Urutan pohon: holding → cabang holding → PT B → cabangnya → PT C → cabangnya.
        $tree = BranchAccess::asTree(Branch::query()->where('company_id', $this->companyId)->get());
        $this->assertSame(
            ['Kantor Pusat', 'Surabaya', 'PT B – Pusat', 'PT B – Depok', 'PT B – Medan', 'PT C – Pusat', 'PT C – Bandung'],
            $tree->pluck('branch_name')->all()
        );
        $this->assertSame([0, 1, 0, 1, 1, 0, 1], $tree->pluck('tree_depth')->all());
        $this->assertSame('PT Boga Rasa', $tree->firstWhere('branch_name', 'PT B – Medan')->entity_name);
    }

    public function test_location_form_offers_pt_then_branch(): void
    {
        $this->as('holding');
        $this->get(route('locations.index'))->assertOk()
            ->assertSee('data-branch-tree', false)
            ->assertSee('data-entity="' . $this->b['ptb'] . '"', false)
            ->assertSee('<optgroup label="PT Cahaya">', false)
            ->assertSee('branch-tree.js', false);

        // Form lain (tambah aset, user) memakai pilihan PT → cabang yang sama.
        $this->get(route('assets.create'))->assertOk()->assertSee('id="assetBranch" class="form-select" data-branch-tree', false)
            ->assertSee('data-entity-name="PT Cahaya"', false);
        $this->get(route('users.index'))->assertOk()->assertSee('data-entity="' . $this->b['ptc'] . '"', false);

        // Admin PT B: hanya cabang PT B yang bisa dipilih.
        $this->as('ptb');
        $this->get(route('locations.index'))->assertOk()->assertSee('PT B – Medan')->assertDontSee('PT C – Bandung');
    }

    public function test_pt_admin_sees_only_own_pt_assets_users_and_reports(): void
    {
        $this->as('holding');
        $this->assertSame(13, Asset::query()->count());

        $this->as('ptb');
        $this->assertSame(6, Asset::query()->count());
        $this->assertSame(0, Asset::query()->where('branch_id', $this->b['bandung'])->count());

        // Tabel Users: hanya user PT B.
        $columns = [];
        foreach (['name' => 'users.name', 'nik' => 'users.nik'] as $data => $name) {
            $columns[] = ['data' => $data, 'name' => $name, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']];
        }
        $names = collect($this->getJson(route('users.data', ['draw' => 1, 'start' => 0, 'length' => 50, 'columns' => $columns, 'search' => ['value' => '', 'regex' => 'false']]))
            ->assertOk()->json('data'))->map(fn ($r) => trim(strip_tags($r['name'])))->sort()->values()->all();
        $this->assertSame(['Admin Depok', 'Admin PT B', 'Staf PT B'], $names);

        // Laporan "semua cabang" = PT B saja; cabang PT lain tidak bisa dipilih.
        Sanctum::actingAs($this->u['ptb']);
        $this->getJson('/api/v1/reports')->assertOk()->assertJsonPath('data.report.kpi.total_assets', 6);
        $this->getJson('/api/v1/reports?branch_id=' . $this->b['depok'])->assertOk()->assertJsonPath('data.report.kpi.total_assets', 3);
        $this->getJson('/api/v1/reports?branch_id=' . $this->b['bandung'])->assertOk()->assertJsonPath('data.report.kpi.total_assets', 6);
        $this->assertCount(3, $this->getJson('/api/v1/reports')->json('data.branches'));

        // Admin cabang biasa tetap hanya cabangnya.
        $this->as('depok');
        $this->assertSame(3, Asset::query()->count());
    }

    public function test_audit_trail_and_branch_transfers_are_scoped(): void
    {
        DB::table('audit_logs')->insert([
            ['company_id' => $this->companyId, 'user_id' => $this->u['bandung']->id, 'user_name' => 'Staf Bandung', 'event' => 'updated', 'module' => 'asset', 'description' => 'Rahasia PT C', 'created_at' => now()],
            ['company_id' => $this->companyId, 'user_id' => $this->u['depok']->id, 'user_name' => 'Admin Depok', 'event' => 'updated', 'module' => 'asset', 'description' => 'Aktivitas Depok', 'created_at' => now()],
        ]);

        // Beranda admin PT: "aktivitas terbaru" hanya dari user PT-nya.
        $this->as('ptb');
        $descriptions = app(\App\Services\Dashboard\DashboardMetrics::class)->build($this->u['ptb'])['recentActivity']->pluck('description');
        $this->assertContains('Aktivitas Depok', $descriptions);
        $this->assertNotContains('Rahasia PT C', $descriptions);

        // Mutasi antar cabang di dalam PT B terlihat; mutasi PT C tidak.
        $mk = fn ($from, $to) => DB::table('branch_transfers')->insertGetId([
            'company_id' => $this->companyId, 'transfer_no' => 'MT-' . Str::random(6), 'from_branch_id' => $this->b[$from], 'to_branch_id' => $this->b[$to],
            'status' => 'sent', 'sent_by' => $this->u['holding']->id, 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $inside = $mk('depok', 'medan');
        $other = $mk('ptc', 'bandung');
        $ids = app(\App\Services\Branch\BranchTransferService::class)->visibleQuery($this->u['ptb'])->pluck('id')->all();
        $this->assertContains($inside, $ids);
        $this->assertNotContains($other, $ids);
    }

    public function test_asset_request_menu_badge_only_counts_own_pt(): void
    {
        // Permintaan aset di Kantor Pusat (holding), menunggu persetujuan biasa.
        DB::table('asset_requests')->insert([
            'company_id' => $this->companyId, 'branch_id' => $this->b['ho'], 'request_no' => 'PA-1', 'item_name' => 'Laptop',
            'quantity' => 1, 'estimated_price' => 1000000, 'reason' => 'Karyawan baru di pusat', 'status' => 'pending',
            'requested_by' => $this->u['holding']->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $badge = 'asset-requests?status=pending';

        // Admin PT C & cabang PT B: tidak melihat badge permintaan holding.
        $this->actingAs($this->u['ptc'])->get(route('handovers.index'))->assertOk()->assertDontSee($badge, false);
        $this->actingAs($this->u['ptc'])->get(route('asset-requests.index', ['status' => 'all']))->assertOk()->assertDontSee('PA-1');
        BranchAccess::flush();
        $this->actingAs($this->u['depok'])->get(route('handovers.index'))->assertOk()->assertDontSee($badge, false);

        // Admin holding lain melihat badge.
        BranchAccess::flush();
        $other = $this->user($this->adminRole, 'ho', 'Admin Holding 2');
        $this->actingAs($other)->get(route('handovers.index'))->assertOk()->assertSee($badge, false);
        $this->actingAs($other)->get(route('asset-requests.index'))->assertOk()->assertSee('PA-1');
    }

    public function test_without_enterprise_feature_pt_admin_is_a_normal_branch_admin(): void
    {
        $this->subscribe('PROFESSIONAL');

        $this->assertSame([$this->b['ptb']], BranchAccess::restrictedBranchIds($this->u['ptb']));
        $this->as('ptb');
        $this->assertSame(2, Asset::query()->count());
    }

    public function test_holding_sets_up_pt_structure_and_pt_admin_cannot_change_it(): void
    {
        $this->as('holding');
        $this->get(route('branches.index'))->assertOk()->assertSee('Anak perusahaan')->assertSee('Holding · Kantor Pusat')->assertSee('id="f_kind_entity"', false)
            ->assertSee('id="f_parent_id"', false)->assertSee('Cabang PT Boga Rasa');
        // Medan dipindah ke PT C.
        $this->post(route('branches.update', $this->b['medan']), [
            'branch_name' => 'PT B – Medan', 'status' => 1, 'parent_id' => $this->b['ptc'], 'is_entity' => 0, 'legal_name' => '',
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($this->b['ptc'], (int) Branch::find($this->b['medan'])->parent_id);

        // Tidak boleh berputar: PT B menginduk ke cabangnya sendiri.
        $this->post(route('branches.update', $this->b['ptb']), [
            'branch_name' => 'PT B – Pusat', 'status' => 1, 'parent_id' => $this->b['depok'], 'is_entity' => 1,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Admin PT B mengedit kantornya: struktur PT tidak ikut berubah (form PT tidak tampil).
        $this->as('ptb');
        $this->get(route('branches.index'))->assertOk()->assertSee('PT B – Depok')->assertDontSee('PT C – Bandung')
            ->assertDontSee('id="f_parent_id"', false);
        $this->post(route('branches.update', $this->b['ptb']), [
            'branch_name' => 'PT B – Pusat Baru', 'status' => 1, 'parent_id' => '', 'is_entity' => 0,
        ], ['Accept' => 'application/json'])->assertOk();
        $ptb = Branch::find($this->b['ptb']);
        $this->assertSame('PT B – Pusat Baru', $ptb->branch_name);
        $this->assertTrue($ptb->is_entity);

        // Admin PT B tidak bisa mengedit cabang PT C.
        $this->post(route('branches.update', $this->b['bandung']), ['branch_name' => 'X', 'status' => 1], ['Accept' => 'application/json'])
            ->assertStatus(403);
    }
}
