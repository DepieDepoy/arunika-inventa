<?php

namespace Tests\Feature;

use App\Models\ApprovalStep;
use App\Models\Asset;
use App\Models\AssetDisposal;
use App\Models\AssetDisposalRequest;
use App\Models\Department;
use App\Models\JobLevel;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Approval\ApprovalChain;
use App\Support\PlanFeatures;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Struktur organisasi + approval berjenjang (fitur paket) + import struktur.
 */
class ApprovalChainTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private int $adminRole;
    private int $staffRole;
    /** @var array<string, JobLevel> */
    private array $lv = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);
        PlanFeatures::flush();

        $code = 'TAC' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'PT ' . $code, 'company_code' => $code, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->adminRole = $this->role('Administrator', 'administrator', []);
        $this->staffRole = $this->role('Karyawan', 'karyawan', ['asset.view', 'asset.dispose']);

        foreach (['Staf', 'Koordinator', 'Jr SPV', 'SPV', 'Manager', 'GM', 'Direktur'] as $i => $name) {
            $this->lv[$name] = JobLevel::create(['company_id' => $this->companyId, 'name' => $name, 'rank' => $i + 1]);
        }
    }

    private function role(string $name, string $code, array $permissions): int
    {
        $id = DB::table('roles')->insertGetId(['company_id' => $this->companyId, 'role_name' => $name, 'role_code' => $code, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('permissions')->whereIn('permission_code', $permissions)->pluck('id') as $pid) {
            DB::table('role_permissions')->insert(['role_id' => $id, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function person(?string $level, ?User $superior = null, bool $admin = false, array $extra = []): User
    {
        return User::factory()->create($extra + [
            'company_id' => $this->companyId, 'role_id' => $admin ? $this->adminRole : $this->staffRole,
            'nik' => (string) random_int(10000000, 99999999), 'phone' => '0812' . random_int(1000000, 9999999),
            'job_level_id' => $level ? $this->lv[$level]->id : null, 'superior_id' => $superior?->id,
        ]);
    }

    private function plan(string $code): void
    {
        $plan = Plan::query()->where('plan_code', $code)->firstOrFail();
        Subscription::create([
            'company_id' => $this->companyId, 'plan_id' => $plan->id, 'kind' => 'regular', 'priority' => 0,
            'billing_cycle' => 'monthly', 'price' => 0, 'total_price' => 0, 'total_storage_bytes' => 1073741824,
            'start_date' => today()->subDay(), 'end_date' => today()->addMonth(), 'status' => 'active', 'payment_status' => 'paid',
        ]);
        PlanFeatures::flush();
    }

    private function names(array $resolved): array
    {
        return array_map(fn ($r) => $r['user']->name, $resolved);
    }

    private function steps(string ...$levels): array
    {
        return array_map(fn ($l) => $this->lv[$l]->id, $levels);
    }

    private function asset(): Asset
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $id = DB::table('assets')->insertGetId([
            'company_id' => $this->companyId, 'branch_id' => \App\Support\BranchAccess::headOffice($this->companyId)->id,
            'category_id' => 1, 'sub_category_id' => 1, 'vendor_id' => 1, 'responsible_user_id' => null,
            'asset_code' => 'AST-' . random_int(100000, 999999), 'asset_name' => 'Laptop Uji', 'status' => 1,
            'purchase_price' => 10000000, 'purchase_date' => now()->subYears(2)->toDateString(),
            'qr_token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        return Asset::withoutGlobalScopes()->findOrFail($id);
    }

    /*
    |--------------------------------------------------------------------------
    | PENENTUAN PENYETUJU
    |--------------------------------------------------------------------------
    */

    public function test_picks_first_superior_meeting_each_minimum_level(): void
    {
        $dir = $this->person('Direktur', null, false, ['name' => 'Dina Direktur']);
        $mgr = $this->person('Manager', $dir, false, ['name' => 'Mira Manager']);
        $spv = $this->person('SPV', $mgr, false, ['name' => 'Sari SPV']);
        $jr = $this->person('Jr SPV', $spv, false, ['name' => 'Joko JrSPV']);
        $koor = $this->person('Koordinator', $jr, false, ['name' => 'Kiki Koor']);
        $staf = $this->person('Staf', $koor);

        $chain = app(ApprovalChain::class);

        // Koordinator dilewati (di bawah Jr SPV).
        $this->assertSame(['Joko JrSPV', 'Sari SPV'], $this->names($chain->resolve($staf, $this->steps('Jr SPV', 'SPV'))));
        $this->assertSame(['Sari SPV', 'Mira Manager'], $this->names($chain->resolve($staf, $this->steps('SPV', 'Manager'))));
    }

    public function test_missing_levels_go_one_step_higher_in_the_chain(): void
    {
        $dir = $this->person('Direktur', null, false, ['name' => 'Dina Direktur']);
        $gm = $this->person('GM', $dir, false, ['name' => 'Gani GM']);
        $mgr = $this->person('Manager', $gm, false, ['name' => 'Mira Manager']);
        $spv = $this->person('SPV', $mgr, false, ['name' => 'Sari SPV']);

        $chain = app(ApprovalChain::class);

        // Tidak ada Jr SPV: tahap 1 = SPV, tahap 2 = atasan di atasnya (Manager).
        $staf = $this->person('Staf', $spv);
        $this->assertSame(['Sari SPV', 'Mira Manager'], $this->names($chain->resolve($staf, $this->steps('Jr SPV', 'SPV'))));

        // Tidak ada SPV & Manager: atasan langsung GM, lalu Direktur.
        $staf2 = $this->person('Staf', $gm);
        $this->assertSame(['Gani GM', 'Dina Direktur'], $this->names($chain->resolve($staf2, $this->steps('SPV', 'Manager'))));
    }

    public function test_department_head_and_top_level_fallbacks(): void
    {
        $dir = $this->person('Direktur', null, false, ['name' => 'Dina Direktur']);
        $head = $this->person('Manager', $dir, false, ['name' => 'Hadi Kepala IT']);
        $it = Department::create(['company_id' => $this->companyId, 'name' => 'IT', 'head_user_id' => $head->id]);

        $chain = app(ApprovalChain::class);

        // Tanpa atasan → mulai dari kepala departemen, lalu naik.
        $staf = $this->person('Staf', null, false, ['department_id' => $it->id]);
        $this->assertSame(['Hadi Kepala IT', 'Dina Direktur'], $this->names($chain->resolve($staf, $this->steps('SPV', 'Manager'))));

        // Sub-departemen tanpa kepala → kepala departemen induk.
        $hse = Department::create(['company_id' => $this->companyId, 'name' => 'HSE', 'parent_id' => $it->id]);
        $hseStaf = $this->person('Staf', null, false, ['department_id' => $hse->id]);
        $this->assertSame(['Hadi Kepala IT'], $this->names($chain->resolve($hseStaf, $this->steps('SPV'))));

        // Tanpa atasan & departemen → level tertinggi; tahap 2 dilewati (tidak ada lagi di atasnya).
        $loner = $this->person('Staf');
        $resolved = $chain->resolve($loner, $this->steps('SPV', 'Manager'));
        $this->assertSame(['Dina Direktur'], $this->names($resolved));
        $this->assertSame('top_level', $resolved[0]['reason']);

        // Direktur mengajukan: tidak pernah menyetujui pengajuannya sendiri.
        $this->assertSame([], $chain->resolve($dir, $this->steps('SPV')));
    }

    /*
    |--------------------------------------------------------------------------
    | PENGHAPUSAN ASET DENGAN APPROVAL BERJENJANG
    |--------------------------------------------------------------------------
    */

    private function chainSetup(): array
    {
        $this->plan('ENTERPRISE');
        DB::table('companies')->where('id', $this->companyId)->update([
            'disposal_requires_approval' => true,
            'approval_flows' => json_encode(['disposal' => ['steps' => $this->steps('SPV', 'Manager')]]),
        ]);

        $admin = $this->person(null, null, true, ['name' => 'Ana Admin']);
        $mgr = $this->person('Manager', null, false, ['name' => 'Mira Manager']);
        $spv = $this->person('SPV', $mgr, false, ['name' => 'Sari SPV']);
        $staf = $this->person('Staf', $spv, false, ['name' => 'Toni Staf']);

        return [$admin, $mgr, $spv, $staf];
    }

    private function submit(User $by, Asset $asset)
    {
        $response = $this->actingAs($by)->post(route('assets.dispose', encryptId($asset->id)), [
            'disposal_type' => 'scrapped', 'disposal_date' => today()->toDateString(), 'proceeds' => 0, 'notes' => 'Mati total', 'confirm' => 1,
        ]);

        return $response;
    }

    public function test_disposal_walks_the_chain_step_by_step(): void
    {
        [$admin, $mgr, $spv, $staf] = $this->chainSetup();
        $asset = $this->asset();

        $this->submit($staf, $asset)->assertSessionHas('success');
        $req = AssetDisposalRequest::withoutGlobalScopes()->firstOrFail();

        $steps = ApprovalStep::query()->orderBy('step_no')->get();
        $this->assertSame([$spv->id, $mgr->id], $steps->pluck('approver_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['pending', 'waiting'], $steps->pluck('status')->all());
        // Hanya penyetuju tahap 1 yang diberi tahu.
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $spv->id)->count());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $admin->id)->count());

        // Administrator bukan penyetuju tahap ini → ditolak.
        $this->actingAs($admin)->post(route('approvals.disposal.approve', $req->id))->assertSessionHas('error');
        // Manager belum gilirannya.
        $this->actingAs($mgr)->post(route('approvals.disposal.approve', $req->id))->assertSessionHas('error');

        // SPV (role biasa, tanpa hak dispose_approve) melihat & menyetujui dari Persetujuan Saya.
        $this->actingAs($spv)->get(route('approvals.index'))->assertOk()->assertSee($req->request_no)->assertSee('Setujui &amp; teruskan', false);
        $this->actingAs($spv)->post(route('approvals.disposal.approve', $req->id), ['decision_note' => 'Cek fisik OK'])->assertSessionHas('success');

        $this->assertSame(Asset::STATUS_ACTIVE, (int) $asset->fresh()->status);
        $this->assertSame('pending', $req->fresh()->status);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $mgr->id)->count());

        // Halaman aset menampilkan tahap yang sedang berjalan.
        $this->actingAs($staf)->get(route('assets.show', encryptId($asset->id)))->assertOk()->assertSee('Mira Manager');

        $this->actingAs($mgr)->post(route('approvals.disposal.approve', $req->id))->assertSessionHas('success');

        $this->assertSame(Asset::STATUS_DISPOSED, (int) $asset->fresh()->status);
        $this->assertSame('approved', $req->fresh()->status);
        $this->assertSame($mgr->id, (int) AssetDisposal::firstOrFail()->approved_by);
        $this->assertSame(['approved', 'approved'], ApprovalStep::query()->orderBy('step_no')->pluck('status')->all());
    }

    public function test_reject_at_first_step_cancels_the_rest(): void
    {
        [, $mgr, $spv, $staf] = $this->chainSetup();
        $asset = $this->asset();
        $this->submit($staf, $asset);
        $req = AssetDisposalRequest::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($spv)->post(route('approvals.disposal.reject', $req->id), ['decision_note' => 'Masih bisa diperbaiki'])->assertSessionHas('success');

        $this->assertSame('rejected', $req->fresh()->status);
        $this->assertSame(['rejected', 'cancelled'], ApprovalStep::query()->orderBy('step_no')->pluck('status')->all());
        $this->assertSame(Asset::STATUS_ACTIVE, (int) $asset->fresh()->status);
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $mgr->id)->count());
    }

    public function test_without_the_plan_feature_disposal_uses_regular_approval(): void
    {
        [$admin, , $spv, $staf] = $this->chainSetup();
        // Turun ke Professional: aturan tersimpan tapi tidak dipakai.
        Subscription::query()->update(['status' => 'cancelled']);
        $this->plan('PROFESSIONAL');

        $asset = $this->asset();
        $this->submit($staf, $asset)->assertSessionHas('success');
        $req = AssetDisposalRequest::withoutGlobalScopes()->firstOrFail();

        $this->assertSame(0, ApprovalStep::count());
        // SPV tanpa hak menyetujui tidak bisa; Administrator bisa (perilaku lama).
        $this->actingAs($spv)->post(route('approvals.disposal.approve', $req->id))->assertSessionHas('error');
        $this->actingAs($admin)->post(route('assets.disposals.requests.approve', $req->id))->assertSessionHas('success');
        $this->assertSame(Asset::STATUS_DISPOSED, (int) $asset->fresh()->status);

        // Menu Struktur Organisasi tertutup untuk paket ini.
        $this->actingAs($admin)->get(route('organization.index'))->assertRedirect(route('dashboard.home'));
    }

    /*
    |--------------------------------------------------------------------------
    | HALAMAN STRUKTUR ORGANISASI
    |--------------------------------------------------------------------------
    */

    public function test_admin_manages_levels_members_and_rules(): void
    {
        $this->plan('ENTERPRISE');
        $admin = $this->person(null, null, true);
        $mgr = $this->person('Manager');
        $staf = $this->person('Staf');

        foreach (['members', 'levels', 'departments', 'rules', 'import'] as $tab) {
            $this->actingAs($admin)->get(route('organization.index', ['tab' => $tab]))->assertOk();
        }

        // Drag & drop: Staf dipindah dari paling bawah ke posisi kedua dari atas (urutan atas = tertinggi).
        $order = ['Direktur', 'Staf', 'GM', 'Manager', 'SPV', 'Jr SPV', 'Koordinator'];
        $this->actingAs($admin)->postJson(route('organization.levels.reorder'), ['order' => array_map(fn ($n) => $this->lv[$n]->id, $order)])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame(6, $this->lv['Staf']->fresh()->rank);
        $this->assertSame(7, $this->lv['Direktur']->fresh()->rank);
        $this->assertSame(1, $this->lv['Koordinator']->fresh()->rank);
        // Daftar tidak lengkap ditolak.
        $this->actingAs($admin)->postJson(route('organization.levels.reorder'), ['order' => [$this->lv['Staf']->id]])->assertStatus(422);

        // Level yang dipakai karyawan tidak bisa dihapus.
        $this->actingAs($admin)->delete(route('organization.levels.destroy', $this->lv['Manager']->id))->assertSessionHas('error');

        // Atasan tidak boleh membuat rantai berputar.
        $this->actingAs($admin)->post(route('organization.members.update', $staf->id), ['superior_id' => $mgr->id])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('organization.members.update', $mgr->id), ['superior_id' => $staf->id])->assertSessionHas('error');

        // Tahap berikutnya tidak boleh lebih rendah.
        $this->actingAs($admin)->post(route('organization.rules.update'), ['disposal_steps' => $this->steps('Manager', 'SPV')])->assertSessionHas('error');
        $this->actingAs($admin)->post(route('organization.rules.update'), ['disposal_steps' => $this->steps('SPV', 'Manager')])->assertSessionHas('success');
        $this->assertSame($this->steps('SPV', 'Manager'), \App\Models\Company::find($this->companyId)->approvalSteps('disposal'));

        // Aturan permintaan aset (proses terpisah).
        $this->actingAs($admin)->post(route('organization.rules.update'), ['process' => 'asset_request', 'disposal_steps' => $this->steps('Manager')])->assertSessionHas('success');
        $this->assertSame($this->steps('Manager'), \App\Models\Company::find($this->companyId)->approvalSteps('asset_request'));

        // Pratinjau rantai menampilkan kedua proses sekaligus.
        $this->actingAs($admin)->get(route('organization.index', ['tab' => 'rules', 'preview_user' => $staf->id]))->assertOk()
            ->assertSee($mgr->name)->assertSeeInOrder(['Penghapusan aset', $mgr->name, 'Permintaan aset', $mgr->name]);

        // Autocomplete atasan: karyawan itu sendiri & bawahannya tidak ditampilkan.
        $ids = collect($this->actingAs($admin)->getJson(route('organization.users.search', ['exclude' => $mgr->id]))->assertOk()->json('results'))->pluck('id');
        $this->assertFalse($ids->contains($mgr->id));
        $this->assertFalse($ids->contains($staf->id)); // bawahan Manager
        $this->assertTrue($ids->contains($admin->id));
        $this->assertCount(1, $this->actingAs($admin)->getJson(route('organization.users.search', ['q' => $staf->nik]))->json('results'));

        // Kartu paket menampilkan fitur premium.
        $this->get(route('landing'))->assertOk()->assertSee('Approval berjenjang mengikuti atasan');

        // Karyawan biasa tidak punya akses.
        $this->actingAs($staf)->get(route('organization.index'))->assertRedirect();
    }

    public function test_import_structure_from_excel(): void
    {
        $this->plan('ENTERPRISE');
        $admin = $this->person(null, null, true);
        $boss = $this->person(null, null, false, ['nik' => 'B001', 'name' => 'Bos']);
        $emp = $this->person(null, null, false, ['nik' => 'E001', 'name' => 'Pegawai']);

        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray([
            ['NIK', 'Nama', 'Jabatan', 'Level', 'Departemen', 'NIK Atasan'],
            ['B001', 'Bos', 'Head of IT', 'Head', 'IT', ''],
            ['E001', 'Pegawai', 'Programmer', '1', 'IT', 'B001'], // angka urutan 1 = Staf
            ['X999', 'Tidak ada', '', '', '', ''],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'org') . '.xlsx';
        (new Xlsx($book))->save($path);

        $response = $this->actingAs($admin)->post(route('organization.import.preview'), [
            'file' => new UploadedFile($path, 'struktur.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ]);
        $response->assertRedirect();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        $this->actingAs($admin)->get(route('organization.index', ['tab' => 'import', 'token' => $query['token']]))
            ->assertOk()->assertSee('Head')->assertSee('X999');

        $this->actingAs($admin)->post(route('organization.import.apply'), ['token' => $query['token']])->assertSessionHas('success');

        $emp->refresh();
        $this->assertSame('Programmer', $emp->job_title);
        $this->assertSame($boss->id, (int) $emp->superior_id);
        $this->assertSame('Staf', $emp->jobLevel->name);
        $this->assertSame('IT', $emp->department->name);
        // Template unduhan: sheet Struktur (pertama), Level, Departemen, Petunjuk + dropdown Level.
        $download = $this->actingAs($admin)->get(route('organization.import.template'));
        $download->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'tpl') . '.xlsx';
        file_put_contents($tmp, $download->streamedContent());
        $loaded = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmp);
        $this->assertSame(['Struktur', 'Level', 'Departemen', 'Petunjuk'], $loaded->getSheetNames());
        $this->assertSame('list', $loaded->getSheet(0)->getCell('D2')->getDataValidation()->getType());
        @unlink($tmp);

        // Level baru ditaruh paling atas.
        $this->assertSame(8, JobLevel::query()->where('company_id', $this->companyId)->where('name', 'Head')->value('rank'));
        @unlink($path);
    }

    public function test_import_tolerates_hidden_spaces_and_flags_only_the_loop(): void
    {
        $this->plan('ENTERPRISE');
        $admin = $this->person(null, null, true);
        $dasril = $this->person(null, null, false, ['nik' => 'CGK13C01D602', 'name' => 'Dasril AS']);
        $andi = $this->person(null, null, false, ['nik' => '3', 'name' => 'Andi Pratama3']);
        $staf = $this->person(null, null, false, ['nik' => '50', 'name' => 'Staf Lima']);

        $nbsp = "\u{00A0}";
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray([
            ['NIK', 'Nama', 'Jabatan', 'Level', 'Departemen', 'NIK Atasan'],
            ['CGK13C01D602', 'Dasril AS', 'Supervisor HR', 'SPV', 'HR', '3'],
            ['3', 'Andi Pratama3', 'Manager HR', 'Manager', 'HR', 'CGK13C01D602' . $nbsp], // spasi tersembunyi
            ['50', 'Staf Lima', 'Staff HR', 'Staf', 'HR', '3'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'org') . '.xlsx';
        (new Xlsx($book))->save($path);

        $response = $this->actingAs($admin)->post(route('organization.import.preview'), [
            'file' => new UploadedFile($path, 'struktur.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ]);
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        // Spasi tersembunyi tidak membuat NIK "tidak ditemukan"; yang ditandai hanya pasangan yang saling menunjuk.
        $this->actingAs($admin)->get(route('organization.index', ['tab' => 'import', 'token' => $query['token']]))
            ->assertOk()->assertDontSee('tidak ditemukan')->assertSee('saling menunjuk', false);

        $this->actingAs($admin)->post(route('organization.import.apply'), ['token' => $query['token']])->assertSessionHas('success');

        // Semua jabatan/level tetap diterapkan; bawahan (Staf Lima) atasannya tetap diisi.
        $this->assertSame('Supervisor HR', $dasril->fresh()->job_title);
        $this->assertSame('Manager HR', $andi->fresh()->job_title);
        $this->assertSame($andi->id, (int) $staf->fresh()->superior_id);
        // Tidak ada putaran di data akhir.
        $this->assertFalse($dasril->fresh()->superior_id && $andi->fresh()->superior_id
            && (int) $dasril->fresh()->superior_id === $andi->id && (int) $andi->fresh()->superior_id === $dasril->id);
        @unlink($path);
    }
}
