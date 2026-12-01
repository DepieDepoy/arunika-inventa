<?php

namespace Tests\Feature;

use App\Models\AssetAssignment;
use App\Models\Branch;
use App\Models\HandoverDocument;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Branch\BranchTransferService;
use App\Support\BranchAccess;
use App\Support\PlanFeatures;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * BAST otomatis: serah terima ke karyawan (perlu konfirmasi), pengembalian, dan mutasi cabang.
 */
class HandoverDocumentTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private int $categoryId;
    private int $ho;
    private int $depok;
    private User $admin;
    private User $employee;
    private User $depokAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);
        PlanFeatures::flush();
        BranchAccess::flush();

        $code = 'TBA' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'PT Induk ' . $code, 'company_code' => $code, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->subscribe('ENTERPRISE');
        $this->categoryId = DB::table('categories')->insertGetId(['company_id' => $this->companyId, 'category_name' => 'Laptop', 'category_code' => 'CT-1', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->ho = BranchAccess::headOffice($this->companyId)->id;
        $ptb = Branch::create(['company_id' => $this->companyId, 'branch_code' => 'CB-1', 'branch_name' => 'PT B', 'is_entity' => true, 'legal_name' => 'PT Boga Rasa', 'status' => 1]);
        $this->depok = Branch::create(['company_id' => $this->companyId, 'branch_code' => 'CB-2', 'branch_name' => 'Depok', 'parent_id' => $ptb->id, 'status' => 1])->id;

        $adminRole = $this->role('Administrator', 'administrator', []);
        $staffRole = $this->role('Karyawan', 'karyawan', ['asset.my']);
        $this->admin = $this->user($adminRole, $this->ho, 'Rina Admin');
        $this->employee = $this->user($staffRole, $this->ho, 'Budi Karyawan');
        $this->depokAdmin = $this->user($adminRole, $this->depok, 'Admin Depok');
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

    private function user(int $roleId, int $branchId, string $name): User
    {
        return User::factory()->create([
            'company_id' => $this->companyId, 'role_id' => $roleId, 'branch_id' => $branchId, 'name' => $name, 'job_title' => $name === 'Rina Admin' ? 'GA Supervisor' : null,
            'nik' => (string) random_int(10000000, 99999999), 'phone' => '0812' . random_int(1000000, 9999999),
        ]);
    }

    private function asset(int $branchId, string $name = 'Laptop Dell'): int
    {
        return DB::table('assets')->insertGetId([
            'company_id' => $this->companyId, 'branch_id' => $branchId, 'category_id' => $this->categoryId,
            'asset_code' => 'AST-' . Str::upper(Str::random(6)), 'asset_name' => $name, 'asset_condition' => 'new', 'status' => 1,
            'brand' => 'Dell', 'model' => 'Latitude 5440', 'serial_number' => 'SN123',
            'purchase_price' => 15000000, 'qr_token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_assignment_creates_bast_that_the_employee_confirms(): void
    {
        $assetId = $this->asset($this->ho);
        $this->actingAs($this->admin)->post(route('assets.assignment.assign', encryptId($assetId)), [
            'user_id' => $this->employee->id, 'start_at' => today()->toDateString(), 'reason' => 'Karyawan baru',
        ])->assertRedirect();

        $doc = HandoverDocument::firstOrFail();
        $this->assertSame('assign', $doc->type);
        $this->assertSame('pending', $doc->status);
        $this->assertSame('Rina Admin', $doc->first_party_name);
        $this->assertSame('GA Supervisor', $doc->first_party_title);
        $this->assertSame('Budi Karyawan', $doc->second_party_name);
        $this->assertSame('Laptop Dell', $doc->items[0]['name']);
        $this->assertSame('BAST-' . now()->format('Ym') . '-0001', $doc->document_no);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $this->employee->id)->where('data->type', 'handover')->count());

        // Hanya penerima yang bisa konfirmasi.
        $this->actingAs($this->admin)->post(route('handovers.confirm', $doc->id))->assertForbidden();

        $this->actingAs($this->employee)->get(route('handovers.index'))->assertOk()->assertSee($doc->document_no)->assertSee('Saya terima');
        $this->actingAs($this->employee)->post(route('handovers.confirm', $doc->id), ['confirm_note' => 'Goresan kecil di sisi kiri'])->assertSessionHas('success');
        $doc->refresh();
        $this->assertSame('confirmed', $doc->status);
        $this->assertSame($this->employee->id, (int) $doc->confirmed_by);

        $this->actingAs($this->employee)->get(route('handovers.print', $doc->id))->assertOk()
            ->assertSee('BERITA ACARA SERAH TERIMA ASET')->assertSee('Budi Karyawan')->assertSee('SN123')->assertSee('Goresan kecil di sisi kiri')->assertSee('Dikonfirmasi digital');

        // Pengembalian: langsung terkonfirmasi, pihak pertama = karyawan.
        $this->actingAs($this->admin)->post(route('assets.assignment.return', encryptId($assetId)), [
            'end_at' => today()->toDateString(), 'reason' => 'Resign',
        ])->assertRedirect();
        $return = HandoverDocument::where('type', 'return')->firstOrFail();
        $this->assertSame('confirmed', $return->status);
        $this->assertSame('Budi Karyawan', $return->first_party_name);
        $this->assertSame('Rina Admin', $return->second_party_name);
    }

    public function test_branch_transfer_creates_one_bast_with_pt_letterhead(): void
    {
        $a = $this->asset($this->ho, 'Proyektor');
        $b = $this->asset($this->ho, 'Printer');

        $service = app(BranchTransferService::class);
        $this->actingAs($this->admin);
        $transfer = $service->create($this->admin, $this->ho, $this->depok, [$a, $b], 'Kebutuhan cabang');
        BranchAccess::flush();
        $this->actingAs($this->depokAdmin);
        $service->receive($this->depokAdmin, $transfer->fresh(), 'Gudang');

        $docs = HandoverDocument::where('type', 'branch_transfer')->get();
        $this->assertCount(1, $docs);
        $this->assertCount(2, $docs[0]->items);
        $this->assertSame('confirmed', $docs[0]->status);
        $this->assertSame('PT Boga Rasa', $docs[0]->entity_name);
        $this->assertSame('Admin Depok', $docs[0]->second_party_name);

        // Admin PT B melihat BAST cabangnya di tab "Semua".
        $this->get(route('handovers.index', ['tab' => 'all']))->assertOk()->assertSee($docs[0]->document_no);
        $this->get(route('handovers.print', $docs[0]->id))->assertOk()->assertSee('PT Boga Rasa')->assertSee('Proyektor')->assertSee('Printer');
    }

    public function test_without_feature_no_bast_is_created(): void
    {
        $this->subscribe('PROFESSIONAL');
        $assetId = $this->asset($this->ho);

        AssetAssignment::create(['asset_id' => $assetId, 'user_id' => $this->employee->id, 'start_at' => now(), 'assignment_type' => 'assign', 'created_by' => $this->admin->id]);
        $this->assertSame(0, HandoverDocument::count());
        $this->actingAs($this->employee)->get(route('handovers.index'))->assertRedirect(route('dashboard.home'));
    }
}
