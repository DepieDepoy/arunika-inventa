<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetDisposal;
use App\Models\AssetDisposalRequest;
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
use Tests\TestCase;

/**
 * Aset kelompok (8 lampu ruang meeting) & penghapusan sebagian.
 */
class AssetGroupTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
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

        $code = 'TAG' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'PT ' . $code, 'company_code' => $code, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->subscribe('ENTERPRISE');

        $adminRole = $this->role('Administrator', 'administrator', []);
        $staffRole = $this->role('Staf Aset', 'staf_aset', ['asset.view', 'asset.dispose']);
        $this->admin = $this->user($adminRole);
        $this->admin2 = $this->user($adminRole);
        $this->staff = $this->user($staffRole);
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
            'nik' => (string) random_int(100000, 999999), 'phone' => '0812' . random_int(1000000, 9999999),
        ]);
    }

    private function lamps(): Asset
    {
        $categoryId = DB::table('categories')->insertGetId(['company_id' => $this->companyId, 'category_name' => 'Lampu', 'category_code' => 'CT-' . random_int(10, 99), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('assets')->insertGetId([
            'company_id' => $this->companyId, 'branch_id' => BranchAccess::headOffice($this->companyId)->id, 'category_id' => $categoryId,
            'asset_code' => 'AST-LMP01', 'asset_name' => 'Lampu Ruang Meeting', 'quantity' => 8, 'unit' => 'pcs', 'status' => 1,
            'purchase_price' => 800000, 'purchase_date' => now()->subMonth()->toDateString(),
            'location' => 'Ruang Meeting Lt.2', 'qr_token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Asset::withoutGlobalScopes()->findOrFail($id);
    }

    private function dispose(User $by, Asset $asset, array $extra = [])
    {
        return $this->actingAs($by)->post(route('assets.dispose', encryptId($asset->id)), $extra + [
            'disposal_type' => 'scrapped', 'disposal_date' => today()->toDateString(), 'proceeds' => 0, 'notes' => 'Putus', 'confirm' => 1,
        ]);
    }

    public function test_group_asset_shows_quantity_and_form_field(): void
    {
        $asset = $this->lamps();
        $this->assertSame('8 pcs', $asset->quantityLabel());

        $this->actingAs($this->admin)->get(route('assets.show', encryptId($asset->id)))->assertOk()
            ->assertSee('× 8 pcs')->assertSee('Jumlah unit yang dihapus');
        $this->actingAs($this->admin)->get(route('assets.create'))->assertOk()->assertSee('name="quantity"', false);

        // Paket tanpa fitur: isian jumlah unit tidak tampil.
        $this->subscribe('PROFESSIONAL');
        $this->actingAs($this->admin)->get(route('assets.create'))->assertOk()->assertDontSee('name="quantity"', false);
    }

    public function test_partial_disposal_splits_units_and_keeps_the_rest_active(): void
    {
        $asset = $this->lamps();

        $this->dispose($this->staff, $asset, ['quantity' => 9])->assertSessionHas('error');
        $this->dispose($this->staff, $asset, ['quantity' => 2])->assertSessionHas('success');

        $asset->refresh();
        $this->assertSame(Asset::STATUS_ACTIVE, (int) $asset->status);
        $this->assertSame(6, (int) $asset->quantity);
        $this->assertEquals(600000, (float) $asset->purchase_price);

        $part = Asset::withoutGlobalScopes()->where('split_from_id', $asset->id)->firstOrFail();
        $this->assertSame('AST-LMP01-H1', $part->asset_code);
        $this->assertSame(2, (int) $part->quantity);
        $this->assertEquals(200000, (float) $part->purchase_price);
        $this->assertSame(Asset::STATUS_DISPOSED, (int) $part->status);
        $this->assertSame('Ruang Meeting Lt.2', $part->location);

        $disposal = AssetDisposal::firstOrFail();
        $this->assertSame($part->id, (int) $disposal->asset_id);
        $this->assertSame(2, (int) $disposal->quantity);

        // Sisa semua unit: aset asal dihapuskan seluruhnya (tanpa pecahan baru).
        $this->dispose($this->staff, $asset->fresh())->assertSessionHas('success');
        $this->assertSame(Asset::STATUS_DISPOSED, (int) $asset->fresh()->status);
        $this->assertSame(1, Asset::withoutGlobalScopes()->where('split_from_id', $asset->id)->count());
    }

    public function test_partial_disposal_through_approval(): void
    {
        DB::table('companies')->where('id', $this->companyId)->update(['disposal_requires_approval' => true]);
        $asset = $this->lamps();

        $this->dispose($this->staff, $asset, ['quantity' => 3])->assertSessionHas('success');
        $req = AssetDisposalRequest::firstOrFail();
        $this->assertSame(3, (int) $req->quantity);
        $this->assertSame(8, (int) $asset->fresh()->quantity); // belum berubah sebelum disetujui

        $this->actingAs($this->admin)->post(route('assets.disposals.requests.approve', $req->id))->assertSessionHas('success');
        $this->assertSame(5, (int) $asset->fresh()->quantity);
        $this->assertSame(3, (int) Asset::withoutGlobalScopes()->where('split_from_id', $asset->id)->value('quantity'));
    }
}
