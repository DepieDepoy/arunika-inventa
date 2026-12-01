<?php

namespace Tests\Feature;

use App\Models\AssetRequest;
use App\Models\ChecklistTemplate;
use App\Models\MaintenanceChecklist;
use App\Models\MaintenanceRequest;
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
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * API mobile: token multi-perangkat (perbaikan "tiba-tiba ter-logout") dan fitur
 * Enterprise (fitur di /me, permintaan aset, persetujuan, checklist, konfirmasi pelapor).
 */
class MobileApiEnterpriseTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private string $companyCode;
    private int $categoryId;
    private User $admin;
    private User $tech;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        PlanFeatures::flush();
        BranchAccess::flush();

        $this->companyCode = 'TMA' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'PT ' . $this->companyCode, 'company_code' => $this->companyCode, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            'maintenance_requires_confirmation' => true, 'maintenance_confirm_days' => 3, 'asset_requires_approval' => true,
        ]);
        Subscription::create([
            'company_id' => $this->companyId, 'plan_id' => Plan::where('plan_code', 'ENTERPRISE')->value('id'), 'kind' => 'regular',
            'billing_cycle' => 'monthly', 'price' => 0, 'total_price' => 0, 'total_storage_bytes' => 1073741824,
            'start_date' => today()->subDay(), 'end_date' => today()->addMonth(), 'status' => 'active', 'payment_status' => 'paid',
        ]);
        $this->categoryId = DB::table('categories')->insertGetId(['company_id' => $this->companyId, 'category_name' => 'Elektronik', 'category_code' => 'CT-1', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->admin = $this->user($this->role('Administrator', 'administrator', []));
        $this->tech = $this->user($this->role('Teknisi', 'teknisi', ['asset.view', 'maintenance.view', 'maintenance.create', 'maintenance.edit', 'maintenance.history']));
        $this->employee = $this->user($this->role('Karyawan', 'karyawan', ['asset.my', 'maintenance.create', 'asset.request']));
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
            'company_id' => $this->companyId, 'role_id' => $roleId, 'status' => 1,
            'nik' => (string) random_int(10000000, 99999999), 'phone' => '0812' . random_int(1000000, 9999999),
        ]);
    }

    private function login(array $extra = []): string
    {
        return $this->postJson('/api/v1/login', $extra + ['login' => $this->employee->email, 'password' => 'password', 'device_name' => 'Vasetra Android'])
            ->assertOk()->json('data.token');
    }

    private function asToken(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_login_on_another_device_does_not_log_out_the_first(): void
    {
        $phone = $this->login();
        $tablet = $this->login(['device_name' => 'Vasetra Android']);

        // Dulu: login kedua menghapus token pertama → 401 "Sesi berakhir".
        $this->asToken($phone)->getJson('/api/v1/me')->assertOk();
        $this->asToken($tablet)->getJson('/api/v1/me')->assertOk();

        // Login ulang dari instalasi yang sama (device_id sama) hanya mencabut token lamanya.
        $a = $this->login(['device_id' => 'install-A']);
        $a2 = $this->login(['device_id' => 'install-A']);
        $this->asToken($a)->getJson('/api/v1/me')->assertUnauthorized();
        $this->asToken($a2)->getJson('/api/v1/me')->assertOk();
        $this->asToken($phone)->getJson('/api/v1/me')->assertOk();

        // Maksimal 5 perangkat aktif.
        for ($i = 0; $i < 6; $i++) {
            $this->login(['device_id' => 'extra-' . $i]);
        }
        $this->assertSame(5, PersonalAccessToken::query()->where('tokenable_id', $this->employee->id)->count());
    }

    public function test_me_lists_enterprise_features(): void
    {
        Sanctum::actingAs($this->employee);

        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.features.maintenance_confirmation', true)
            ->assertJsonPath('data.features.maintenance_checklist', true)
            ->assertJsonPath('data.features.asset_requires_approval', true)
            ->assertJsonPath('data.features.pending_approvals', 0);
        $this->assertContains('maintenance_confirmation', $this->getJson('/api/v1/me')->json('data.features.plan_features'));
    }

    public function test_asset_request_flow_through_api(): void
    {
        Sanctum::actingAs($this->employee);
        $id = $this->postJson('/api/v1/asset-requests', [
            'item_name' => 'Laptop staf baru', 'quantity' => 2, 'estimated_price' => 12000000,
            'category_id' => $this->categoryId, 'needed_by' => today()->addWeek()->toDateString(), 'reason' => 'Karyawan baru bagian keuangan',
        ])->assertCreated()->assertJsonPath('data.request.status', 'pending')->json('data.request.id');

        $this->getJson('/api/v1/asset-requests')->assertOk()->assertJsonPath('data.requests.0.id', $id)
            ->assertJsonPath('data.requests.0.can_withdraw', true);

        // Pengaju tidak bisa menyetujui sendiri.
        $this->postJson("/api/v1/asset-requests/{$id}/approve")->assertStatus(422)->assertJsonPath('code', 'APPROVAL_NOT_ALLOWED');

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/asset-requests/{$id}")->assertOk()->assertJsonPath('data.request.can_decide', true);
        $this->postJson("/api/v1/asset-requests/{$id}/reject", ['decision_note' => 'x'])->assertStatus(422);
        $this->postJson("/api/v1/asset-requests/{$id}/approve", ['decision_note' => 'OK'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame(AssetRequest::STATUS_APPROVED, AssetRequest::findOrFail($id)->status);

        // Inbox approval berjenjang kosong (perusahaan ini tanpa rantai atasan).
        $this->getJson('/api/v1/approvals')->assertOk()->assertJsonPath('data.pending_count', 0);
    }

    private function inProgressRequest(): int
    {
        $sub = DB::table('sub_categories')->insertGetId(['company_id' => $this->companyId, 'category_id' => $this->categoryId, 'sub_category_name' => 'AC Split', 'sub_category_code' => 'SC-' . random_int(10, 99), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $assetId = DB::table('assets')->insertGetId([
            'company_id' => $this->companyId, 'branch_id' => BranchAccess::headOffice($this->companyId)->id,
            'category_id' => $this->categoryId, 'sub_category_id' => $sub, 'responsible_user_id' => $this->employee->id,
            'asset_code' => 'AST-' . random_int(100000, 999999), 'asset_name' => 'AC Ruang Meeting', 'asset_condition' => 'new', 'status' => 1,
            'purchase_price' => 5000000, 'qr_token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $template = ChecklistTemplate::create(['company_id' => $this->companyId, 'name' => 'Checklist AC', 'is_active' => true]);
        $template->items()->create(['sort_order' => 1, 'label' => 'Filter dibersihkan', 'type' => 'ok', 'required' => true]);
        $template->items()->create(['sort_order' => 2, 'label' => 'Suhu udara keluar', 'type' => 'number', 'unit' => '°C', 'min_value' => 14, 'max_value' => 20, 'required' => true]);
        $template->targets()->create(['category_id' => $this->categoryId, 'sub_category_id' => $sub]);

        return DB::table('maintenance_requests')->insertGetId([
            'company_id' => $this->companyId, 'asset_id' => $assetId, 'requested_by' => $this->employee->id, 'handled_by' => $this->tech->id,
            'request_type' => 'repair', 'description' => 'AC tidak dingin', 'status' => 'in_progress', 'handled_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function completePayload(array $extra = []): array
    {
        return $extra + [
            'action_taken' => 'Isi freon', 'maintenance_date' => today()->toDateString(),
            'after_photos' => [UploadedFile::fake()->image('after.jpg')],
        ];
    }

    public function test_checklist_and_reporter_confirmation_through_api(): void
    {
        $id = $this->inProgressRequest();
        Sanctum::actingAs($this->tech);

        $items = $this->getJson("/api/v1/maintenance/team/requests/{$id}")->assertOk()
            ->assertJsonPath('data.checklist.name', 'Checklist AC')
            ->json('data.checklist.items');
        [$ok, $temp] = [$items[0]['id'], $items[1]['id']];

        // Checklist dikirim tapi tidak lengkap → ditolak.
        $this->post("/api/v1/maintenance/team/requests/{$id}/complete", $this->completePayload(['checklist' => [$ok => 'ok']]), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'CHECKLIST_INVALID');

        $this->post("/api/v1/maintenance/team/requests/{$id}/complete", $this->completePayload(['checklist' => [$ok => 'ok', $temp => '24']]), ['Accept' => 'application/json'])
            ->assertOk();

        $checklist = MaintenanceChecklist::where('maintenance_request_id', $id)->firstOrFail();
        $this->assertSame(1, (int) $checklist->issues_count);

        // Pelapor melihat hasil & mengonfirmasi lewat API.
        Sanctum::actingAs($this->employee);
        $this->getJson('/api/v1/me')->assertJsonPath('data.features.pending_confirmations', 1);
        $this->getJson("/api/v1/maintenance-requests/{$id}")->assertOk()
            ->assertJsonPath('data.request.can_confirm', true)
            ->assertJsonPath('data.request.confirmation.status', 'pending')
            ->assertJsonPath('data.checklist_result.issues_count', 1);
        $this->getJson('/api/v1/maintenance-confirmations')->assertOk()
            ->assertJsonPath('data.pending_count', 1)
            ->assertJsonPath('data.requests.0.checklist_result.answers.1.is_issue', true);

        $followUp = $this->postJson("/api/v1/maintenance-confirmations/{$id}/reject", ['note' => 'Masih tidak dingin'])
            ->assertOk()->assertJsonPath('data.follow_up_created', true)->json('data.follow_up_request_id');
        $this->assertSame($id, (int) MaintenanceRequest::findOrFail($followUp)->follow_up_of_id);
        $this->postJson("/api/v1/maintenance-confirmations/{$id}/confirm")->assertStatus(422)->assertJsonPath('code', 'ALREADY_CONFIRMED');
    }

    public function test_old_app_without_checklist_can_still_complete(): void
    {
        $id = $this->inProgressRequest();
        Sanctum::actingAs($this->tech);

        $this->post("/api/v1/maintenance/team/requests/{$id}/complete", $this->completePayload(), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('completed', MaintenanceRequest::findOrFail($id)->status);
        $this->assertSame(0, MaintenanceChecklist::where('maintenance_request_id', $id)->count());

        // Setelah semua user update, server bisa mewajibkan checklist.
        config(['mobile.checklist_required' => true]);
        $id2 = $this->inProgressRequest();
        $this->post("/api/v1/maintenance/team/requests/{$id2}/complete", $this->completePayload(), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'CHECKLIST_INVALID');
    }
}
