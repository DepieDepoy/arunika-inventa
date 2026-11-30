<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetDisposal;
use App\Models\AssetDisposalRequest;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Approval penghapusan aset: OFF = perilaku lama (langsung dihapuskan),
 * ON = diajukan dulu, berlaku setelah disetujui orang lain.
 */
class AssetDisposalApprovalTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private User $admin;   // Administrator (punya semua hak, termasuk menyetujui)
    private User $admin2;  // Administrator kedua
    private User $staff;   // Staf: boleh mengajukan penghapusan, tidak boleh menyetujui

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        // Langganan tidak relevan di sini; hak akses (permission) tetap diperiksa.
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);

        $code = 'TDA' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'PT ' . $code, 'company_code' => $code, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $adminRole = $this->role('Administrator', 'administrator', []);
        $staffRole = $this->role('Staf Aset', 'staf_aset', ['asset.view', 'asset.dispose']);

        $this->admin = $this->user($adminRole);
        $this->admin2 = $this->user($adminRole);
        $this->staff = $this->user($staffRole);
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
            'nik' => (string) random_int(100000, 999999), 'phone' => '0812' . random_int(1000000, 9999999),
        ]);
    }

    private function asset(): Asset
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $id = DB::table('assets')->insertGetId([
            'company_id' => $this->companyId, 'branch_id' => $this->admin->branch_id,
            'category_id' => 1, 'sub_category_id' => 1, 'vendor_id' => 1, 'responsible_user_id' => null,
            'asset_code' => 'AST-' . random_int(100000, 999999), 'asset_name' => 'Laptop Uji', 'status' => 1,
            'purchase_price' => 10000000, 'purchase_date' => now()->subYears(2)->toDateString(),
            'qr_token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Asset::withoutGlobalScopes()->findOrFail($id);
    }

    private function approvalOn(): void
    {
        DB::table('companies')->where('id', $this->companyId)->update(['disposal_requires_approval' => true]);
    }

    private function submit(User $by, Asset $asset, array $extra = [])
    {
        return $this->actingAs($by)->post(route('assets.dispose', encryptId($asset->id)), $extra + [
            'disposal_type' => 'scrapped', 'disposal_date' => today()->toDateString(), 'proceeds' => 0, 'notes' => 'Mati total', 'confirm' => 1,
        ]);
    }

    public function test_approval_off_disposes_immediately_like_before(): void
    {
        $asset = $this->asset();
        $this->submit($this->staff, $asset)->assertSessionHas('success');

        $this->assertSame(Asset::STATUS_DISPOSED, (int) $asset->fresh()->status);
        $this->assertSame(0, AssetDisposalRequest::count());
        $this->assertNull(AssetDisposal::first()->approved_by);
    }

    public function test_request_then_approve_by_another_user(): void
    {
        $this->approvalOn();
        $asset = $this->asset();

        $this->submit($this->staff, $asset)->assertSessionHas('success');

        // Aset belum berubah; pengajuan menunggu; penyetuju mendapat notifikasi.
        $this->assertSame(Asset::STATUS_ACTIVE, (int) $asset->fresh()->status);
        $req = AssetDisposalRequest::firstOrFail();
        $this->assertSame('pending', $req->status);
        $this->assertMatchesRegularExpression('/^PH-\d{6}-0001$/', $req->request_no);
        $this->assertSame(0, AssetDisposal::count());
        $this->assertSame(2, DB::table('notifications')->where('type', \App\Notifications\GlobalNotification::class)->count());

        // Halaman aset: banner menunggu persetujuan, tombol ajukan disembunyikan, pengaju bisa menarik.
        $this->actingAs($this->staff)->get(route('assets.show', encryptId($asset->id)))->assertOk()
            ->assertSee('Menunggu persetujuan penghapusan')->assertSee('Tarik pengajuan')->assertDontSee('data-bs-target="#disposeModal"', false);

        // Tidak bisa diajukan dua kali.
        $this->submit($this->staff, $asset)->assertSessionHas('error');
        $this->assertSame(1, AssetDisposalRequest::count());

        // Staf tanpa hak menyetujui ditolak oleh middleware (kembali dengan pesan "tidak punya hak akses").
        $this->actingAs($this->staff)->post(route('assets.disposals.requests.approve', $req->id))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame('pending', $req->fresh()->status);

        // Halaman pengajuan tampil untuk penyetuju.
        $this->actingAs($this->admin)->get(route('assets.disposals.requests'))->assertOk()->assertSee($req->request_no)->assertSee('Setujui');

        $this->actingAs($this->admin)->post(route('assets.disposals.requests.approve', $req->id), ['decision_note' => 'OK, sesuai BA'])
            ->assertSessionHas('success');

        $asset->refresh();
        $this->assertSame(Asset::STATUS_DISPOSED, (int) $asset->status);
        $disposal = AssetDisposal::firstOrFail();
        $this->assertSame($this->staff->id, (int) $disposal->created_by);
        $this->assertSame($this->admin->id, (int) $disposal->approved_by);
        $this->assertNotNull($disposal->approved_at);
        $req->refresh();
        $this->assertSame('approved', $req->status);
        $this->assertSame($disposal->id, (int) $req->asset_disposal_id);
        $this->assertSame('OK, sesuai BA', $req->decision_note);
    }

    public function test_requester_cannot_approve_own_request(): void
    {
        $this->approvalOn();
        $asset = $this->asset();
        $this->submit($this->admin, $asset);
        $req = AssetDisposalRequest::firstOrFail();

        $this->actingAs($this->admin)->post(route('assets.disposals.requests.approve', $req->id))->assertSessionHas('error');
        $this->assertSame('pending', $req->fresh()->status);
        $this->assertSame(Asset::STATUS_ACTIVE, (int) $asset->fresh()->status);

        // Administrator lain boleh.
        $this->actingAs($this->admin2)->post(route('assets.disposals.requests.approve', $req->id))->assertSessionHas('success');
        $this->assertSame(Asset::STATUS_DISPOSED, (int) $asset->fresh()->status);
    }

    public function test_reject_needs_reason_and_keeps_asset_active(): void
    {
        $this->approvalOn();
        $asset = $this->asset();
        $this->submit($this->staff, $asset);
        $req = AssetDisposalRequest::firstOrFail();

        $this->actingAs($this->admin)->post(route('assets.disposals.requests.reject', $req->id), ['decision_note' => ''])->assertSessionHasErrors('decision_note');
        $this->actingAs($this->admin)->post(route('assets.disposals.requests.reject', $req->id), ['decision_note' => 'Masih bisa diperbaiki'])->assertSessionHas('success');

        $this->assertSame('rejected', $req->fresh()->status);
        $this->assertSame(Asset::STATUS_ACTIVE, (int) $asset->fresh()->status);
        $this->assertSame(0, AssetDisposal::count());

        // Setelah ditolak boleh diajukan lagi; nomor berikutnya.
        $this->submit($this->staff, $asset)->assertSessionHas('success');
        $this->assertSame(2, AssetDisposalRequest::count());
        $this->assertStringEndsWith('-0002', AssetDisposalRequest::latest('id')->first()->request_no);
    }

    public function test_requester_can_withdraw(): void
    {
        $this->approvalOn();
        $asset = $this->asset();
        $this->submit($this->staff, $asset);
        $req = AssetDisposalRequest::firstOrFail();

        $this->actingAs($this->staff)->post(route('assets.disposals.requests.withdraw', $req->id))->assertSessionHas('success');
        $this->assertSame('withdrawn', $req->fresh()->status);

        // Pengajuan yang sudah ditarik tidak bisa disetujui.
        $this->actingAs($this->admin)->post(route('assets.disposals.requests.approve', $req->id))->assertSessionHas('error');
        $this->assertSame(Asset::STATUS_ACTIVE, (int) $asset->fresh()->status);
    }

    public function test_admin_turns_setting_on_from_company_profile(): void
    {
        $this->actingAs($this->admin)->post(route('company.update'), ['company_name' => 'PT Baru', 'disposal_requires_approval' => 1])->assertSessionHasNoErrors();
        $this->assertTrue((bool) DB::table('companies')->where('id', $this->companyId)->value('disposal_requires_approval'));

        $this->actingAs($this->admin)->post(route('company.update'), ['company_name' => 'PT Baru'])->assertSessionHasNoErrors();
        $this->assertFalse((bool) DB::table('companies')->where('id', $this->companyId)->value('disposal_requires_approval'));
    }
}
