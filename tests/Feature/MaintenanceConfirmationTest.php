<?php

namespace Tests\Feature;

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
use Tests\TestCase;

/**
 * Konfirmasi pelapor setelah perbaikan selesai (fitur Enterprise, diaktifkan per perusahaan).
 */
class MaintenanceConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private string $companyCode;
    private User $admin;
    private User $tech;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);
        PlanFeatures::flush();
        BranchAccess::flush();

        $this->companyCode = 'TMF' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'PT ' . $this->companyCode, 'company_code' => $this->companyCode, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            'maintenance_requires_confirmation' => true, 'maintenance_confirm_days' => 3,
        ]);
        $this->subscribe('ENTERPRISE');

        $this->admin = $this->user($this->role('Administrator', 'administrator', []));
        $this->tech = $this->user($this->role('Teknisi', 'teknisi', ['asset.view', 'maintenance.view', 'maintenance.create', 'maintenance.edit', 'maintenance.history']));
        $this->employee = $this->user($this->role('Karyawan', 'karyawan', ['asset.my', 'maintenance.create']));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/public/documents/' . $this->companyCode));
        parent::tearDown();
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

    /** Request perbaikan milik karyawan yang sedang dikerjakan teknisi. */
    private function inProgressRequest(): int
    {
        $categoryId = DB::table('categories')->where('company_id', $this->companyId)->value('id')
            ?: DB::table('categories')->insertGetId(['company_id' => $this->companyId, 'category_name' => 'Elektronik', 'category_code' => 'CT-1', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $assetId = DB::table('assets')->insertGetId([
            'company_id' => $this->companyId, 'branch_id' => BranchAccess::headOffice($this->companyId)->id, 'category_id' => $categoryId,
            'responsible_user_id' => $this->employee->id,
            'asset_code' => 'AST-' . random_int(100000, 999999), 'asset_name' => 'AC Ruang Meeting', 'asset_condition' => 'new', 'status' => 1,
            'purchase_price' => 5000000, 'qr_token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('maintenance_requests')->insertGetId([
            'company_id' => $this->companyId, 'asset_id' => $assetId, 'requested_by' => $this->employee->id, 'handled_by' => $this->tech->id,
            'request_type' => 'repair', 'description' => 'AC tidak dingin', 'status' => 'in_progress', 'handled_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function complete(int $requestId): void
    {
        $this->actingAs($this->tech)->post(route('maintenance.requests.complete', $requestId), [
            'action_taken' => 'Isi freon', 'maintenance_date' => today()->toDateString(),
            'after_photos' => [UploadedFile::fake()->image('after.jpg')],
        ], ['Accept' => 'application/json'])->assertOk()->assertJson(['success' => true]);
    }

    public function test_completed_request_waits_for_reporter_and_can_be_confirmed(): void
    {
        $id = $this->inProgressRequest();
        $this->complete($id);

        $request = MaintenanceRequest::findOrFail($id);
        $this->assertSame('completed', $request->status);
        $this->assertSame('pending', $request->confirmation_status);
        $this->assertTrue($request->confirmation_due_at->between(now()->addDays(3)->subMinute(), now()->addDays(3)->addMinute()));

        // Pelapor mendapat notifikasi yang mengarah ke halaman konfirmasi.
        $notification = $this->employee->notifications()->latest()->first();
        $this->assertTrue((bool) ($notification->data['needs_confirmation'] ?? false));

        $this->actingAs($this->employee)->get(route('maintenance.confirmations.index'))
            ->assertOk()->assertSee('AC Ruang Meeting')->assertSee('Isi freon');
        $this->actingAs($this->employee)->get(route('my-assets.index'))->assertOk()->assertSee(route('maintenance.confirmations.index'));

        // Orang lain (termasuk teknisi) tidak bisa mengonfirmasi.
        $this->actingAs($this->tech)->post(route('maintenance.confirmations.confirm', $id))->assertForbidden();

        $this->actingAs($this->employee)->post(route('maintenance.confirmations.confirm', $id))
            ->assertRedirect(route('maintenance.confirmations.index'));

        $request->refresh();
        $this->assertSame('confirmed', $request->confirmation_status);
        $this->assertSame($this->employee->id, (int) $request->confirmed_by);
        $this->assertNotNull($request->confirmed_at);
        $this->assertSame('confirmed', $this->tech->notifications()->latest()->first()->data['action']);

        // Tidak bisa dikonfirmasi dua kali; teknisi melihat status di detail request.
        $this->actingAs($this->employee)->post(route('maintenance.confirmations.confirm', $id))->assertSessionHasErrors('request');
        $this->actingAs($this->tech)->get(route('maintenance.requests.show', $id))->assertOk()->assertSee('Dikonfirmasi pelapor');
    }

    public function test_not_fixed_creates_follow_up_request(): void
    {
        $id = $this->inProgressRequest();
        $this->complete($id);

        $this->actingAs($this->employee)->post(route('maintenance.confirmations.reject', $id), ['note' => 'x'])
            ->assertSessionHasErrors('note');

        $this->actingAs($this->employee)->post(route('maintenance.confirmations.reject', $id), ['note' => 'AC masih tidak dingin'])
            ->assertRedirect(route('maintenance.confirmations.index'));

        $original = MaintenanceRequest::findOrFail($id);
        $this->assertSame('rejected', $original->confirmation_status);
        $this->assertSame('AC masih tidak dingin', $original->confirmation_note);

        $followUp = MaintenanceRequest::where('follow_up_of_id', $id)->firstOrFail();
        $this->assertSame('pending', $followUp->status);
        $this->assertSame($this->employee->id, (int) $followUp->requested_by);
        $this->assertStringContainsString('AC masih tidak dingin', $followUp->description);

        // Teknisi yang mengerjakan diberi tahu.
        $this->assertTrue($this->tech->notifications()->get()->contains(fn ($n) => ($n->data['action'] ?? null) === 'confirmation_rejected'));
        $this->actingAs($this->tech)->get(route('maintenance.requests.show', $followUp->id))->assertOk()->assertSee('#' . $id);
    }

    public function test_unanswered_confirmation_is_auto_confirmed(): void
    {
        $id = $this->inProgressRequest();
        $this->complete($id);

        $this->artisan('maintenance:auto-confirm')->assertSuccessful();
        $this->assertSame('pending', MaintenanceRequest::findOrFail($id)->confirmation_status);

        $this->travel(4)->days();
        $this->artisan('maintenance:auto-confirm')->assertSuccessful();
        $this->assertSame('auto_confirmed', MaintenanceRequest::findOrFail($id)->confirmation_status);
    }

    public function test_disabled_setting_keeps_old_flow(): void
    {
        DB::table('companies')->where('id', $this->companyId)->update(['maintenance_requires_confirmation' => false]);

        $id = $this->inProgressRequest();
        $this->complete($id);

        $request = MaintenanceRequest::findOrFail($id);
        $this->assertSame('completed', $request->status);
        $this->assertNull($request->confirmation_status);
    }

    public function test_non_enterprise_plan_has_no_confirmation(): void
    {
        $this->subscribe('PROFESSIONAL');

        $id = $this->inProgressRequest();
        $this->complete($id);

        $this->assertNull(MaintenanceRequest::findOrFail($id)->confirmation_status);
        $this->actingAs($this->employee)->get(route('maintenance.confirmations.index'))->assertRedirect(route('dashboard.home'));

        // Pengaturan tidak tampil dan tidak bisa diubah lewat form.
        $this->actingAs($this->admin)->get(route('company.edit'))->assertOk()->assertDontSee('cpMaintConfirm');
    }

    public function test_admin_sets_confirmation_in_company_profile(): void
    {
        DB::table('companies')->where('id', $this->companyId)->update(['maintenance_requires_confirmation' => false]);

        $this->actingAs($this->admin)->get(route('company.edit'))->assertOk()->assertSee('cpMaintConfirm');
        $this->actingAs($this->admin)->post(route('company.update'), [
            'company_name' => 'PT ' . $this->companyCode, 'maintenance_requires_confirmation' => 1, 'maintenance_confirm_days' => 5,
        ])->assertRedirect(route('company.edit'));

        $company = DB::table('companies')->find($this->companyId);
        $this->assertSame(1, (int) $company->maintenance_requires_confirmation);
        $this->assertSame(5, (int) $company->maintenance_confirm_days);
    }
}
