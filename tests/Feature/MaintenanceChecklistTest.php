<?php

namespace Tests\Feature;

use App\Models\ChecklistTemplate;
use App\Models\MaintenanceChecklist;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\BranchAccess;
use App\Support\PlanFeatures;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Template checklist maintenance: dibuat admin, wajib diisi teknisi saat menyelesaikan
 * maintenance aset dengan kategori / subkategori yang cocok.
 */
class MaintenanceChecklistTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private string $companyCode;
    private int $categoryId;
    private int $subAc;
    private int $subOther;
    private User $admin;
    private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);
        PlanFeatures::flush();
        BranchAccess::flush();

        $this->companyCode = 'TMC' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'PT ' . $this->companyCode, 'company_code' => $this->companyCode, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Subscription::create([
            'company_id' => $this->companyId, 'plan_id' => Plan::where('plan_code', 'ENTERPRISE')->value('id'), 'kind' => 'regular',
            'billing_cycle' => 'monthly', 'price' => 0, 'total_price' => 0, 'total_storage_bytes' => 1073741824,
            'start_date' => today()->subDay(), 'end_date' => today()->addMonth(), 'status' => 'active', 'payment_status' => 'paid',
        ]);

        $this->categoryId = DB::table('categories')->insertGetId(['company_id' => $this->companyId, 'category_name' => 'Elektronik', 'category_code' => 'CT-1', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->subAc = DB::table('sub_categories')->insertGetId(['company_id' => $this->companyId, 'category_id' => $this->categoryId, 'sub_category_name' => 'AC Split', 'sub_category_code' => 'SC-1', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->subOther = DB::table('sub_categories')->insertGetId(['company_id' => $this->companyId, 'category_id' => $this->categoryId, 'sub_category_name' => 'TV', 'sub_category_code' => 'SC-2', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $adminRole = $this->role('Administrator', 'administrator', []);
        $techRole = $this->role('Teknisi', 'teknisi', ['asset.view', 'maintenance.view', 'maintenance.create', 'maintenance.edit', 'maintenance.history']);
        $this->admin = $this->user($adminRole);
        $this->tech = $this->user($techRole);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/public/documents/' . $this->companyCode));
        parent::tearDown();
    }

    private function role(string $name, string $code, array $permissions): int
    {
        $id = DB::table('roles')->insertGetId(['company_id' => $this->companyId, 'role_name' => $name, 'role_code' => $code, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('permissions')->whereIn('permission_code', $permissions)->pluck('id') as $pid) {
            DB::table('role_permissions')->insert(['role_id' => $id, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function user(int $roleId): User
    {
        return User::factory()->create([
            'company_id' => $this->companyId, 'role_id' => $roleId,
            'nik' => (string) random_int(10000000, 99999999), 'phone' => '0812' . random_int(1000000, 9999999),
        ]);
    }

    private function requestFor(int $subCategoryId): int
    {
        $assetId = DB::table('assets')->insertGetId([
            'company_id' => $this->companyId, 'branch_id' => BranchAccess::headOffice($this->companyId)->id,
            'category_id' => $this->categoryId, 'sub_category_id' => $subCategoryId, 'vendor_id' => null,
            'asset_code' => 'AST-' . random_int(100000, 999999), 'asset_name' => 'AC Ruang Meeting', 'asset_condition' => 'new', 'status' => 1,
            'purchase_price' => 5000000, 'qr_token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('maintenance_requests')->insertGetId([
            'company_id' => $this->companyId, 'asset_id' => $assetId, 'requested_by' => $this->admin->id, 'handled_by' => $this->tech->id,
            'request_type' => 'repair', 'description' => 'AC tidak dingin', 'status' => 'in_progress', 'handled_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function complete(int $requestId, array $extra = [])
    {
        return $this->actingAs($this->tech)->post(route('maintenance.requests.complete', $requestId), $extra + [
            'action_taken' => 'Cuci AC & isi freon', 'maintenance_date' => today()->toDateString(),
            'after_photos' => [UploadedFile::fake()->image('after.jpg')],
        ], ['Accept' => 'application/json']);
    }

    private function acTemplate(): ChecklistTemplate
    {
        $this->actingAs($this->admin)->post(route('checklists.starter'), ['starter' => 'ac'])->assertRedirect();
        $template = ChecklistTemplate::firstOrFail();

        // Pasang ke subkategori AC Split dengan butir yang disederhanakan.
        $this->actingAs($this->admin)->post(route('checklists.update', $template->id), [
            'name' => 'Checklist AC Split', 'is_active' => 1, 'sub_category_ids' => [$this->subAc],
            'items' => [
                ['label' => 'Filter dibersihkan', 'type' => 'ok', 'required' => 1],
                ['label' => 'Suhu udara keluar', 'type' => 'number', 'unit' => '°C', 'min_value' => 14, 'max_value' => 20, 'required' => 1],
                ['label' => 'Foto sesudah', 'type' => 'photo', 'required' => 1],
                ['label' => 'Catatan', 'type' => 'text'],
            ],
        ])->assertRedirect(route('checklists.index'));

        return $template->fresh('items');
    }

    public function test_admin_manages_templates(): void
    {
        $this->actingAs($this->admin)->get(route('checklists.index'))->assertOk()->assertSee('Checklist AC Split');
        $template = $this->acTemplate();
        $this->assertCount(4, $template->items);
        $this->actingAs($this->admin)->get(route('checklists.edit', $template->id))->assertOk()->assertSee('Suhu udara keluar');
        $this->actingAs($this->admin)->get(route('checklists.index'))->assertOk()->assertSee('AC Split');

        // Teknisi tidak boleh mengubah template.
        $this->actingAs($this->tech)->get(route('checklists.index'))->assertRedirect();
    }

    public function test_technician_must_fill_checklist_and_issues_are_flagged(): void
    {
        $template = $this->acTemplate();
        [$ok, $temp, $photo] = [$template->items[0]->id, $template->items[1]->id, $template->items[2]->id];
        $requestId = $this->requestFor($this->subAc);

        // Halaman kerja menampilkan checklist.
        $this->actingAs($this->tech)->get(route('maintenance.requests.work', $requestId))->assertOk()->assertSee('Checklist AC Split')->assertSee('Suhu udara keluar');

        // Tanpa checklist → ditolak.
        $this->complete($requestId)->assertStatus(422);
        $this->assertSame('in_progress', DB::table('maintenance_requests')->where('id', $requestId)->value('status'));

        $this->complete($requestId, [
            'checklist' => [$ok => 'not_ok', $temp => '24'],
            'checklist_photo' => [$photo => UploadedFile::fake()->image('ac.jpg')],
        ])->assertOk()->assertJson(['success' => true]);

        $result = MaintenanceChecklist::with('answers')->firstOrFail();
        $this->assertSame(2, $result->issues_count); // Tidak OK + suhu di luar 14–20
        $this->assertSame('Checklist AC Split', $result->template_name);
        $this->assertNotNull($result->answers->firstWhere('type', 'photo')->photo_path);

        // Detail menampilkan hasil; edit template setelahnya tidak mengubah riwayat.
        $this->actingAs($this->admin)->get(route('maintenance.requests.show', $requestId))->assertOk()->assertSee('2 butir perlu perhatian')->assertSee('Suhu udara keluar');
        $template->items()->delete();
        $this->assertCount(4, $result->fresh()->answers);
    }

    public function test_assets_without_template_complete_like_before(): void
    {
        $this->acTemplate();
        $this->complete($this->requestFor($this->subOther))->assertOk()->assertJson(['success' => true]);
        $this->assertSame(0, MaintenanceChecklist::count());
    }

    public function test_seeder_installs_ac_and_car_examples_once(): void
    {
        $this->seed(\Database\Seeders\ChecklistTemplateSeeder::class);
        $this->seed(\Database\Seeders\ChecklistTemplateSeeder::class);

        $names = ChecklistTemplate::where('company_id', $this->companyId)->orderBy('name')->pluck('name')->all();
        $this->assertSame(['Checklist AC Split', 'Checklist Kendaraan (Mobil)'], $names);
        // Otomatis terpasang ke subkategori "AC Split", bukan ke "TV".
        $ac = ChecklistTemplate::where('name', 'Checklist AC Split')->first();
        $this->assertSame([$this->subAc], $ac->targets()->pluck('sub_category_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_feature_follows_plan(): void
    {
        $this->acTemplate();
        // Hanya Enterprise: Professional tidak termasuk.
        Subscription::query()->update(['plan_id' => Plan::where('plan_code', 'PROFESSIONAL')->value('id')]);
        PlanFeatures::flush();

        // Paket tanpa fitur: checklist tidak diminta, menu tertutup.
        $this->complete($this->requestFor($this->subAc))->assertOk();
        $this->actingAs($this->admin)->get(route('checklists.index'))->assertRedirect(route('dashboard.home'));
    }
}
