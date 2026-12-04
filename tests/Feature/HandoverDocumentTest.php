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

    public function test_receiving_transfer_closes_bell_notification_and_links_bast(): void
    {
        $a = $this->asset($this->ho, 'Proyektor');
        $service = app(BranchTransferService::class);
        $this->actingAs($this->admin);
        $transfer = $service->create($this->admin, $this->ho, $this->depok, [$a], null);

        $incoming = fn () => DB::table('notifications')->where('notifiable_id', $this->depokAdmin->id)
            ->where('data->type', 'branch_transfer')->where('data->action', 'sent')->first();
        $this->assertNull($incoming()->read_at);

        // Diproses lewat menu (tanpa klik lonceng) -> notifikasi ikut tertutup.
        BranchAccess::flush();
        $this->actingAs($this->depokAdmin);
        $service->receive($this->depokAdmin, $transfer->fresh(), 'Gudang');
        $this->assertNotNull($incoming()->read_at);
        $this->assertStringContainsString('sudah diterima', json_decode($incoming()->data, true)['title']);

        // Detail mutasi: tombol "Lihat BAST" (web) & handover.print_url (API).
        $doc = HandoverDocument::where('branch_transfer_id', $transfer->id)->firstOrFail();
        $this->get(route('branch-transfers.show', $transfer->id))->assertOk()->assertSee('Lihat BAST')->assertSee($doc->document_no);

        \Laravel\Sanctum\Sanctum::actingAs($this->depokAdmin);
        $url = $this->getJson('/api/v1/branch-transfers/' . $transfer->id)->assertOk()
            ->assertJsonPath('data.transfer.handover.document_no', $doc->document_no)
            ->json('data.transfer.handover.print_url');

        // Tautan cetak bertanda tangan bisa dibuka tanpa login; tanpa tanda tangan ditolak.
        auth()->forgetGuards();
        $this->get($url)->assertOk()->assertSee('BERITA ACARA SERAH TERIMA ASET')->assertSee('Proyektor');
        $this->get('/bast/' . $doc->id . '/print')->assertForbidden();
    }

    public function test_mobile_api_lists_and_confirms_bast(): void
    {
        $assetId = $this->asset($this->ho);
        $this->actingAs($this->admin)->post(route('assets.assignment.assign', encryptId($assetId)), [
            'user_id' => $this->employee->id, 'start_at' => today()->toDateString(), 'reason' => 'Karyawan baru',
        ])->assertRedirect();
        $doc = HandoverDocument::firstOrFail();

        \Laravel\Sanctum\Sanctum::actingAs($this->employee);
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.features.handover_document', true)
            ->assertJsonPath('data.features.pending_handovers', 1);

        $this->getJson('/api/v1/handovers')->assertOk()
            ->assertJsonPath('data.pending_count', 1)
            ->assertJsonPath('data.can_view_all', false)
            ->assertJsonPath('data.handovers.0.document_no', $doc->document_no)
            ->assertJsonPath('data.handovers.0.can_confirm', true);

        $this->getJson('/api/v1/handovers/' . $doc->id)->assertOk()
            ->assertJsonPath('data.handover.items.0.serial_number', 'SN123')
            ->assertJsonPath('data.handover.second_party.name', 'Budi Karyawan');
        // Membuka detail = notifikasi BAST dibaca.
        $this->assertNotNull(DB::table('notifications')->where('notifiable_id', $this->employee->id)->where('data->type', 'handover')->value('read_at'));

        $this->postJson('/api/v1/handovers/' . $doc->id . '/confirm', ['note' => 'Lengkap'])->assertOk()
            ->assertJsonPath('data.handover.status', 'confirmed')
            ->assertJsonPath('data.handover.confirm_note', 'Lengkap');
        $this->postJson('/api/v1/handovers/' . $doc->id . '/confirm')->assertStatus(422)->assertJsonPath('code', 'ALREADY_CONFIRMED');

        // Pemberi (Pihak I) tidak bisa konfirmasi; karyawan lain tidak bisa melihat.
        \Laravel\Sanctum\Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/handovers?tab=all')->assertOk()->assertJsonPath('data.tab', 'all');
        $other = $this->user(DB::table('roles')->where('role_code', 'karyawan')->value('id'), $this->ho, 'Lain');
        \Laravel\Sanctum\Sanctum::actingAs($other);
        $this->getJson('/api/v1/handovers/' . $doc->id)->assertNotFound();

        // Paket tanpa fitur -> 403.
        $this->subscribe('PROFESSIONAL');
        $this->getJson('/api/v1/handovers')->assertStatus(403)->assertJsonPath('code', 'FEATURE_NOT_AVAILABLE');
    }

    public function test_data_before_feature_activation_gets_bast(): void
    {
        // Fitur BAST belum aktif: mutasi & serah terima terjadi tanpa BAST.
        $this->subscribe('PROFESSIONAL');
        $a = $this->asset($this->ho, 'Proyektor');
        $b = $this->asset($this->ho, 'Printer');
        $held = $this->asset($this->ho, 'Laptop Lama');
        $service = app(BranchTransferService::class);
        $this->actingAs($this->admin);
        $t1 = $service->create($this->admin, $this->ho, $this->depok, [$a], null);
        $t2 = $service->create($this->admin, $this->ho, $this->depok, [$b], null);
        BranchAccess::flush();
        $this->actingAs($this->depokAdmin);
        $service->receive($this->depokAdmin, $t1->fresh(), null);
        $service->receive($this->depokAdmin, $t2->fresh(), null);
        AssetAssignment::create(['asset_id' => $held, 'user_id' => $this->employee->id, 'start_at' => now()->subMonth(), 'assignment_type' => 'assign', 'created_by' => $this->admin->id]);
        $this->assertSame(0, HandoverDocument::count());

        // BAST diaktifkan.
        $this->subscribe('ENTERPRISE');

        // Membuka detail mutasi lama langsung membuat BAST-nya.
        $this->get(route('branch-transfers.show', $t1->id))->assertOk()->assertSee('Lihat BAST');
        $this->assertSame(1, HandoverDocument::where('branch_transfer_id', $t1->id)->count());

        // Sisanya lewat perintah, tanpa notifikasi; aman dijalankan ulang.
        $notifications = DB::table('notifications')->count();
        $this->artisan('bast:backfill', ['company' => $this->companyId])
            ->expectsOutputToContain('1 BAST mutasi & 1 BAST serah terima')->assertSuccessful();
        $this->artisan('bast:backfill')->expectsOutputToContain('0 BAST mutasi & 0 BAST serah terima')->assertSuccessful();
        $this->assertSame($notifications, DB::table('notifications')->count());

        $this->assertSame('confirmed', HandoverDocument::where('branch_transfer_id', $t2->id)->value('status'));
        $assign = HandoverDocument::where('type', 'assign')->firstOrFail();
        $this->assertSame('pending', $assign->status);
        $this->assertSame('Budi Karyawan', $assign->second_party_name);
        $this->assertSame('Laptop Lama', $assign->items[0]['name']);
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
