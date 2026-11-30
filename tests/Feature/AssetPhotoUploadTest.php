<?php

namespace Tests\Feature;

use App\Models\AssetPhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Upload foto massal: foto masuk ke aset sesuai kode, disimpan acak di folder PT,
 * dan tidak bisa menyentuh aset PT lain.
 */
class AssetPhotoUploadTest extends TestCase
{
    use RefreshDatabase;

    private array $companyCodes = [];

    protected function tearDown(): void
    {
        foreach ($this->companyCodes as $code) {
            File::deleteDirectory(storage_path('app/public/documents/' . $code));
        }
        parent::tearDown();
    }

    private function company(): int
    {
        $code = 'TPU' . Str::upper(Str::random(8));
        $this->companyCodes[] = $code;

        return DB::table('companies')->insertGetId([
            'company_name' => 'PT ' . $code, 'company_code' => $code, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function asset(int $companyId, string $code, array $extra = []): int
    {
        // Kategori/vendor/PJ tidak relevan untuk tes ini: isi ID dummy tanpa cek foreign key.
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        return DB::table('assets')->insertGetId($extra + [
            'category_id' => 1, 'sub_category_id' => 1, 'vendor_id' => 1, 'responsible_user_id' => 1,
            'company_id' => $companyId, 'asset_code' => $code, 'asset_name' => 'Aset ' . $code,
            'status' => 1, 'qr_token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** User biasa (bukan administrator): hanya melihat aset di cabangnya (kantor pusat otomatis). */
    private function user(int $companyId): User
    {
        $roleId = DB::table('roles')->insertGetId(['company_id' => $companyId, 'role_name' => 'Staff', 'role_code' => 'staff', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return User::factory()->create(['company_id' => $companyId, 'role_id' => $roleId, 'nik' => (string) random_int(100000, 999999), 'phone' => '0812' . random_int(1000000, 9999999)]);
    }

    /** Lewati cek hak akses & langganan (diuji di tempat lain); middleware bawaan Laravel tetap jalan. */
    private function withoutAccessChecks(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckPermission::class,
            \App\Http\Middleware\CheckSubscriptionAccess::class,
            \App\Http\Middleware\CheckSubscriptionActive::class,
        ]);
    }

    private function photo(string $name = 'foto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 40, 40);
    }

    public function test_photos_attach_to_matching_assets_with_random_names(): void
    {
        $this->withoutAccessChecks();
        $companyId = $this->company();
        $user = $this->user($companyId);
        $this->actingAs($user);
        $a = $this->asset($companyId, 'AST-000123', ['branch_id' => $user->branch_id]);
        $b = $this->asset($companyId, 'AST-000124', ['branch_id' => $user->branch_id]);

        $this->get(route('assets.photo-upload'))->assertOk()->assertSee('Upload Foto Massal')->assertSee('AST-000123');

        // Pratinjau: kode dicocokkan (tidak peka huruf besar/kecil), kode asing ditandai.
        $this->postJson(route('assets.photo-upload.check'), ['codes' => [
            ['code' => 'ast-000123', 'files' => 2], ['code' => 'AST-999999', 'files' => 1],
        ]])->assertOk()
            ->assertJsonPath('rows.0.status', 'ok')->assertJsonPath('rows.0.code', 'AST-000123')->assertJsonPath('rows.0.slots', 6)
            ->assertJsonPath('rows.1.status', 'not_found');

        $res = $this->post(route('assets.photo-upload.store'), [
            'photos' => [$this->photo('IMG_2041.jpg'), $this->photo('tampak depan.jpg'), $this->photo('x.jpg'), $this->photo('y.jpg')],
            'codes' => ['AST-000123', 'AST-000123', 'AST-000124', 'AST-999999'],
        ], ['Accept' => 'application/json'])->assertOk();

        $results = $res->json('results');
        $this->assertSame([true, true, true, false], array_column($results, 'ok'));

        $this->assertSame(2, AssetPhoto::where('asset_id', $a)->count());
        $this->assertSame(1, AssetPhoto::where('asset_id', $b)->count());

        // Disimpan seperti upload biasa: folder PT, nama acak {kode}-{uuid}, nama asli dicatat.
        $p = AssetPhoto::where('asset_id', $a)->orderBy('sort_order')->get();
        $code = DB::table('companies')->where('id', $companyId)->value('company_code');
        $this->assertMatchesRegularExpression('#^documents/' . $code . '/assets/img/\d{4}/\d{2}/\d{2}/AST-000123-[0-9a-f-]{36}\.jpg$#', $p[0]->file_path);
        $this->assertFileExists(storage_path('app/public/' . $p[0]->file_path));
        $this->assertSame('IMG_2041.jpg', $p[0]->original_name);
        $this->assertSame([1, 2], $p->pluck('sort_order')->all());
    }

    public function test_limits_other_company_and_disposed_assets(): void
    {
        $this->withoutAccessChecks();
        $companyId = $this->company();
        $otherCompany = $this->company();
        $user = $this->user($companyId);
        $this->actingAs($user);
        $own = ['branch_id' => $user->branch_id];

        $full = $this->asset($companyId, 'AST-FULL', $own);
        $this->asset($companyId, 'AST-DISP', $own + ['status' => 2, 'disposed_at' => now()->toDateString()]);
        $foreign = $this->asset($otherCompany, 'AST-LAIN');
        $otherBranch = DB::table('branches')->insertGetId(['company_id' => $companyId, 'branch_code' => 'CBG2', 'branch_name' => 'Cabang 2', 'is_head_office' => false, 'created_at' => now(), 'updated_at' => now()]);
        $branchAsset = $this->asset($companyId, 'AST-CBG2', ['branch_id' => $otherBranch]);
        foreach (range(1, 5) as $i) {
            AssetPhoto::create(['asset_id' => $full, 'file_path' => "x/$i.jpg", 'sort_order' => $i]);
        }

        $res = $this->post(route('assets.photo-upload.store'), [
            'photos' => [$this->photo(), $this->photo(), $this->photo(), $this->photo(), $this->photo(), UploadedFile::fake()->create('dok.pdf', 10, 'application/pdf')],
            'codes' => ['AST-FULL', 'AST-FULL', 'AST-DISP', 'AST-LAIN', 'AST-CBG2', 'AST-FULL'],
        ], ['Accept' => 'application/json'])->assertOk();

        // Slot ke-6 terisi, foto ke-7 ditolak; aset dihapuskan, aset PT lain,
        // aset cabang lain (user cabang), dan file PDF ditolak.
        $this->assertSame([true, false, false, false, false, false], array_column($res->json('results'), 'ok'));
        $this->assertSame(6, AssetPhoto::where('asset_id', $full)->count());
        $this->assertSame(0, AssetPhoto::where('asset_id', $foreign)->count());
        $this->assertSame(0, AssetPhoto::where('asset_id', $branchAsset)->count());
    }
}
