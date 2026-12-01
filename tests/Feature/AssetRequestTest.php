<?php

namespace Tests\Feature;

use App\Models\ApprovalStep;
use App\Models\Asset;
use App\Models\AssetRequest;
use App\Models\JobLevel;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Asset\AssetCreationService;
use App\Support\BranchAccess;
use App\Support\PlanFeatures;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Permintaan aset: OFF = tambah aset seperti sebelumnya; ON = ajukan → setujui → catat,
 * dengan jalur input langsung (hak khusus + alasan) dan batas nilai.
 */
class AssetRequestTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private int $categoryId;
    private int $vendorId;
    private User $admin;
    private User $admin2;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);
        PlanFeatures::flush();
        BranchAccess::flush();

        $code = 'TAR' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'PT ' . $code, 'company_code' => $code, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->subscribe('ENTERPRISE');

        $this->categoryId = DB::table('categories')->insertGetId(['company_id' => $this->companyId, 'category_name' => 'Elektronik', 'category_code' => 'CT-1', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->vendorId = DB::table('vendors')->insertGetId(['company_id' => $this->companyId, 'vendor_name' => 'Toko A', 'vendor_code' => 'VD-1', 'address' => 'Jl', 'email' => 'a@b.c', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $adminRole = $this->role('Administrator', 'administrator', []);
        $staffRole = $this->role('Staf Aset', 'staf_aset', ['asset.view', 'asset.create', 'asset.request']);
        $this->admin = $this->user($adminRole, 'Ana Admin');
        $this->admin2 = $this->user($adminRole, 'Budi Admin');
        $this->staff = $this->user($staffRole, 'Sinta Staf');
    }

    private function subscribe(string $code): void
    {
        Subscription::create([
            'company_id' => $this->companyId, 'plan_id' => Plan::where('plan_code', $code)->value('id'), 'kind' => 'regular',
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

    private function user(int $roleId, string $name, array $extra = []): User
    {
        return User::factory()->create($extra + [
            'company_id' => $this->companyId, 'role_id' => $roleId, 'name' => $name,
            'nik' => (string) random_int(10000000, 99999999), 'phone' => '0812' . random_int(1000000, 9999999),
        ]);
    }

    private function approvalOn(array $extra = []): void
    {
        DB::table('companies')->where('id', $this->companyId)->update($extra + ['asset_requires_approval' => true]);
    }

    private function storeAsset(User $by, array $extra = [])
    {
        return $this->actingAs($by)->postJson(route('assets.store'), $extra + [
            'asset_name' => 'Laptop Uji', 'category_id' => $this->categoryId, 'vendor_id' => $this->vendorId,
            'asset_condition' => 'new', 'purchase_price' => 15000000, 'maintenance_required' => 0, 'status' => 1,
        ]);
    }

    public function test_off_adds_assets_directly_like_before(): void
    {
        $this->storeAsset($this->staff)->assertOk()->assertJson(['success' => true]);
        $asset = Asset::withoutGlobalScopes()->firstOrFail();
        $this->assertNull($asset->entry_source);
        $this->assertNull($asset->asset_request_id);
        $this->actingAs($this->staff)->get(route('assets.create'))->assertOk();
    }

    public function test_money_with_thousand_dots_is_saved_as_number(): void
    {
        $this->storeAsset($this->staff, ['purchase_price' => '25.000.000', 'residual_value' => '1.500.000'])->assertOk();
        $asset = Asset::withoutGlobalScopes()->firstOrFail();
        $this->assertEquals(25000000, (float) $asset->purchase_price);
        $this->assertEquals(1500000, (float) $asset->residual_value);

        $this->actingAs($this->staff)->post(route('asset-requests.store'), [
            'item_name' => 'Proyektor', 'quantity' => 1, 'estimated_price' => '7.250.000', 'needed_by' => today()->addWeek()->toDateString(), 'reason' => 'Ruang meeting baru di lantai 3',
        ])->assertSessionHasNoErrors();
        $this->assertEquals(7250000, (float) AssetRequest::firstOrFail()->estimated_price);

        // Angka mentah (mis. dari aplikasi mobile) tidak berubah.
        $this->assertSame('15000000.50', \App\Http\Middleware\NormalizeMoneyInput::toNumber('15000000.50'));
        $this->assertSame('1250000.5', \App\Http\Middleware\NormalizeMoneyInput::toNumber('1.250.000,5'));
    }

    public function test_on_blocks_direct_entry_without_permission(): void
    {
        $this->approvalOn();

        $this->storeAsset($this->staff)->assertStatus(422)->assertJsonPath('errors.asset_request.0', fn ($m) => str_contains($m, 'Permintaan Aset'));
        $this->assertSame(0, Asset::withoutGlobalScopes()->count());
        $this->actingAs($this->staff)->get(route('assets.create'))->assertRedirect(route('asset-requests.create'));
        $this->actingAs($this->staff)->get(route('assets.index'))->assertOk()->assertSee('Ajukan Aset');

        // Tera AI juga tidak bisa melewati aturan ini.
        $this->expectException(\RuntimeException::class);
        app(AssetCreationService::class)->create($this->staff, ['asset_name' => 'X', 'category_id' => $this->categoryId, 'vendor_id' => $this->vendorId, 'purchase_price' => 500000]);
    }

    public function test_threshold_allows_cheap_assets(): void
    {
        $this->approvalOn(['asset_direct_max_price' => 1000000]);

        $this->storeAsset($this->staff, ['purchase_price' => 750000])->assertOk();
        $this->assertSame('threshold', Asset::withoutGlobalScopes()->first()->entry_source);
        $this->storeAsset($this->staff, ['purchase_price' => 1500000])->assertStatus(422);
    }

    public function test_direct_entry_needs_reason_and_notifies_approvers(): void
    {
        $this->approvalOn();

        $this->storeAsset($this->admin)->assertStatus(422);
        $this->storeAsset($this->admin, ['entry_reason' => 'legacy', 'entry_note' => 'Gudang B'])->assertOk();

        $asset = Asset::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('direct', $asset->entry_source);
        $this->assertStringContainsString('Gudang B', $asset->entry_note);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $this->admin2->id)->count());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $this->admin->id)->count());
    }

    public function test_request_approve_then_record_assets(): void
    {
        $this->approvalOn();

        $this->actingAs($this->staff)->post(route('asset-requests.store'), [
            'item_name' => 'Laptop staf baru', 'category_id' => $this->categoryId, 'quantity' => 2, 'estimated_price' => 12000000,
            'needed_by' => today()->addWeek()->toDateString(), 'reason' => 'Dua staf IT baru mulai bulan depan',
        ])->assertRedirect(route('asset-requests.index'));

        $req = AssetRequest::firstOrFail();
        $this->assertMatchesRegularExpression('/^PA-\d{6}-0001$/', $req->request_no);
        $this->assertSame(2, DB::table('notifications')->count()); // dua administrator

        // Pengaju tidak bisa menyetujui sendiri, dan belum bisa dicatat sebelum disetujui.
        $this->actingAs($this->staff)->post(route('asset-requests.approve', $req->id))->assertSessionHas('error');
        $this->storeAsset($this->admin, ['asset_request_id' => $req->id])->assertStatus(422);

        $this->actingAs($this->admin)->post(route('asset-requests.approve', $req->id), ['decision_note' => 'OK'])->assertSessionHas('success');
        $this->assertSame('approved', $req->fresh()->status);

        // Halaman permintaan & form tambah aset dari permintaan.
        $this->actingAs($this->admin)->get(route('asset-requests.index'))->assertOk()->assertSee('Catat sebagai aset');
        $this->actingAs($this->staff)->get(route('assets.create', ['request' => $req->id]))->assertOk()->assertSee($req->request_no)->assertSee('Laptop staf baru');

        $this->storeAsset($this->staff, ['asset_request_id' => $req->id])->assertOk();
        $this->assertSame(1, $req->fresh()->fulfilled_quantity);
        $this->assertSame('approved', $req->fresh()->status);

        $this->storeAsset($this->staff, ['asset_request_id' => $req->id])->assertOk();
        $this->assertSame('fulfilled', $req->fresh()->status);
        $this->assertSame(2, Asset::withoutGlobalScopes()->where('asset_request_id', $req->id)->where('entry_source', 'request')->count());

        // Sudah terpenuhi: tidak bisa dipakai lagi.
        $this->storeAsset($this->staff, ['asset_request_id' => $req->id])->assertStatus(422);
    }

    public function test_reject_and_withdraw(): void
    {
        $this->approvalOn();
        $make = fn () => $this->actingAs($this->staff)->post(route('asset-requests.store'), ['item_name' => 'Printer', 'quantity' => 1, 'needed_by' => today()->addWeek()->toDateString(), 'reason' => 'Printer lama rusak total']);

        $make();
        $req = AssetRequest::latest('id')->first();
        $this->actingAs($this->admin)->post(route('asset-requests.reject', $req->id), ['decision_note' => 'Masih ada stok'])->assertSessionHas('success');
        $this->assertSame('rejected', $req->fresh()->status);

        $make();
        $req2 = AssetRequest::latest('id')->first();
        $this->actingAs($this->staff)->post(route('asset-requests.withdraw', $req2->id))->assertSessionHas('success');
        $this->assertSame('withdrawn', $req2->fresh()->status);
    }

    public function test_request_follows_superior_chain_when_configured(): void
    {
        $this->approvalOn();
        $spvLevel = JobLevel::create(['company_id' => $this->companyId, 'name' => 'SPV', 'rank' => 2]);
        $mgrLevel = JobLevel::create(['company_id' => $this->companyId, 'name' => 'Manager', 'rank' => 3]);
        DB::table('companies')->where('id', $this->companyId)->update(['approval_flows' => json_encode(['asset_request' => ['steps' => [$spvLevel->id, $mgrLevel->id]]])]);

        $karyawanRole = $this->role('Karyawan', 'karyawan', ['asset.my', 'asset.request']);
        $mgr = $this->user($karyawanRole, 'Mira Manager', ['job_level_id' => $mgrLevel->id]);
        $spv = $this->user($karyawanRole, 'Sari SPV', ['job_level_id' => $spvLevel->id, 'superior_id' => $mgr->id]);
        $this->staff->update(['superior_id' => $spv->id]);

        $this->actingAs($this->staff)->post(route('asset-requests.store'), ['item_name' => 'Kursi kerja', 'quantity' => 3, 'needed_by' => today()->addWeek()->toDateString(), 'reason' => 'Kursi lama patah semua'])->assertRedirect();
        $req = AssetRequest::firstOrFail();
        $this->assertSame([$spv->id, $mgr->id], ApprovalStep::orderBy('step_no')->pluck('approver_id')->map(fn ($v) => (int) $v)->all());

        // Administrator bukan penyetuju tahap → ditolak.
        $this->actingAs($this->admin)->post(route('asset-requests.approve', $req->id))->assertSessionHas('error');

        $this->actingAs($spv)->get(route('approvals.index'))->assertOk()->assertSee($req->request_no)->assertSee('Kursi kerja');
        $this->actingAs($spv)->post(route('asset-requests.approve', $req->id))->assertSessionHas('success');
        $this->assertSame('pending', $req->fresh()->status);
        $this->actingAs($mgr)->post(route('asset-requests.approve', $req->id))->assertSessionHas('success');
        $this->assertSame('approved', $req->fresh()->status);
    }

    public function test_company_profile_toggle(): void
    {
        $this->actingAs($this->admin)->post(route('company.update'), ['company_name' => 'PT X', 'asset_requires_approval' => 1, 'asset_direct_max_price' => 500000])->assertSessionHasNoErrors();
        $row = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertTrue((bool) $row->asset_requires_approval);
        $this->assertEquals(500000, (float) $row->asset_direct_max_price);
    }

    public function test_list_is_limited_by_period_but_open_requests_always_show(): void
    {
        $make = fn (string $no, string $status, $createdAt) => DB::table('asset_requests')->insert([
            'company_id' => $this->companyId, 'request_no' => $no, 'item_name' => 'Barang ' . $no, 'quantity' => 1,
            'reason' => 'Uji periode daftar', 'status' => $status, 'requested_by' => $this->staff->id,
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
        $make('PA-OLD-DONE', 'fulfilled', now()->subYears(2));
        $make('PA-OLD-WAIT', 'pending', now()->subYears(2));
        $make('PA-NEW-DONE', 'rejected', now()->subDays(5));

        // Bawaan 3 bulan: yang lama & sudah selesai tidak tampil; yang masih menunggu tetap tampil.
        $this->actingAs($this->admin)->get(route('asset-requests.index', ['status' => 'all']))->assertOk()
            ->assertSee('PA-OLD-WAIT')->assertSee('PA-NEW-DONE')->assertDontSee('PA-OLD-DONE');

        // Pilih tanggal sendiri mencakup 3 tahun → muncul.
        $this->actingAs($this->admin)->get(route('asset-requests.index', [
            'status' => 'all', 'period' => 'custom', 'from' => now()->subYears(3)->toDateString(), 'to' => today()->toDateString(),
        ]))->assertOk()->assertSee('PA-OLD-DONE');

        // 30 hari & hanya yang ditolak.
        $this->actingAs($this->admin)->get(route('asset-requests.index', ['status' => 'rejected', 'period' => '30']))->assertOk()
            ->assertSee('PA-NEW-DONE')->assertDontSee('PA-OLD-DONE');
    }
}
