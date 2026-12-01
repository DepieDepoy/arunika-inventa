<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Complaint;
use App\Models\ComplaintPoint;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\BotGuard;
use App\Support\BranchAccess;
use App\Support\PlanFeatures;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * QR Keluhan: laporan publik tanpa login masuk ke cabang & PT pemilik titik QR.
 */
class ComplaintTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;
    private string $companyCode;
    private array $b = [];
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);
        PlanFeatures::flush();
        BranchAccess::flush();
        RateLimiter::clear('complaint-ip:127.0.0.1');

        $this->companyCode = 'TKL' . Str::upper(Str::random(6));
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name' => 'Holding ' . $this->companyCode, 'company_code' => $this->companyCode, 'status' => 1,
            'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->subscribe('ENTERPRISE');

        $this->b['ho'] = BranchAccess::headOffice($this->companyId)->id;
        $this->b['ptb'] = Branch::create(['company_id' => $this->companyId, 'branch_code' => 'CB-1', 'branch_name' => 'PT B', 'is_entity' => true, 'legal_name' => 'PT Boga Rasa', 'status' => 1])->id;
        $this->b['depok'] = Branch::create(['company_id' => $this->companyId, 'branch_code' => 'CB-2', 'branch_name' => 'Depok', 'parent_id' => $this->b['ptb'], 'status' => 1])->id;
        $this->b['bandung'] = Branch::create(['company_id' => $this->companyId, 'branch_code' => 'CB-3', 'branch_name' => 'Bandung', 'status' => 1])->id;

        $admin = $this->role('Administrator', 'administrator', []);
        $tech = $this->role('Teknisi', 'teknisi', ['maintenance.view', 'complaint.view']);
        $staff = $this->role('Karyawan', 'karyawan', ['asset.my']);
        $this->u['holding'] = $this->user($admin, 'ho');
        $this->u['ptb'] = $this->user($admin, 'ptb');
        $this->u['depokTech'] = $this->user($tech, 'depok');
        $this->u['bandungTech'] = $this->user($tech, 'bandung');
        $this->u['depokStaff'] = $this->user($staff, 'depok');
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

    private function user(int $roleId, string $branch): User
    {
        return User::factory()->create([
            'company_id' => $this->companyId, 'role_id' => $roleId, 'branch_id' => $this->b[$branch], 'status' => 1,
            'nik' => (string) random_int(10000000, 99999999), 'phone' => '0812' . random_int(1000000, 9999999),
        ]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            BotGuard::HONEYPOT => '',
            BotGuard::TIMESTAMP => Crypt::encryptString((string) (time() - 30)),
            'kind' => 'unsafe',
            'description' => 'Lantai licin dekat pintu toilet, belum ada tanda.',
            'reporter_name' => 'Pengunjung',
        ];
    }

    private function createPoint(string $as, string $branch, string $name = 'Toilet Lt.2'): ComplaintPoint
    {
        BranchAccess::flush();
        $this->actingAs($this->u[$as])->post(route('complaints.points.store'), ['branch_id' => $this->b[$branch], 'name' => $name])
            ->assertRedirect(route('complaints.points.index'));

        return ComplaintPoint::query()->latest('id')->firstOrFail();
    }

    public function test_public_report_goes_to_the_branch_and_pt_of_the_qr(): void
    {
        $point = $this->createPoint('holding', 'depok');
        $this->actingAs($this->u['holding'])->get(route('complaints.points.print', $point->id))->assertOk()->assertSee('PT Boga Rasa')->assertSee($point->publicUrl());

        // Publik (tanpa login) membuka & mengirim laporan.
        auth()->logout();
        $this->get(route('complaints.public.show', $point->token))->assertOk()->assertSee('PT Boga Rasa')->assertSee('Depok')->assertSee('Toilet Lt.2');
        $this->post(route('complaints.public.store', $point->token), $this->payload(['photo' => UploadedFile::fake()->image('lantai.jpg')]))
            ->assertRedirect(route('complaints.public.show', $point->token))
            ->assertSessionHas('sent', 'KL-' . now()->format('Ym') . '-0001');

        $complaint = Complaint::firstOrFail();
        $this->assertSame($this->b['depok'], (int) $complaint->branch_id);
        $this->assertNotNull($complaint->photo_path);
        $this->assertFileExists(storage_path('app/public/' . $complaint->photo_path));

        // Notifikasi: teknisi Depok, admin PT B, holding — bukan teknisi Bandung / karyawan.
        $notified = DB::table('notifications')->where('data->type', 'complaint')->pluck('notifiable_id')->map(fn ($id) => (int) $id)->all();
        $this->assertEqualsCanonicalizing([$this->u['depokTech']->id, $this->u['ptb']->id, $this->u['holding']->id], $notified);

        // Pelapor memantau status lewat link pribadi.
        $this->get($complaint->trackingUrl())->assertOk()->assertSee($complaint->ticket_no)->assertSee('Baru');

        // Teknisi Depok menindaklanjuti; teknisi Bandung tidak melihatnya.
        BranchAccess::flush();
        $this->actingAs($this->u['bandungTech'])->get(route('complaints.index'))->assertOk()->assertDontSee($complaint->ticket_no);
        $this->actingAs($this->u['bandungTech'])->post(route('complaints.update', $complaint->id), ['status' => 'resolved', 'resolution_note' => 'x'])->assertNotFound();

        BranchAccess::flush();
        $this->actingAs($this->u['depokTech'])->get(route('complaints.index'))->assertOk()->assertSee($complaint->ticket_no);
        $this->actingAs($this->u['depokTech'])->post(route('complaints.update', $complaint->id), ['status' => 'resolved', 'resolution_note' => 'ok'])
            ->assertSessionHasErrors('resolution_note');
        $this->actingAs($this->u['depokTech'])->post(route('complaints.update', $complaint->id), ['status' => 'resolved', 'resolution_note' => 'Sudah dipasang tanda lantai basah'])
            ->assertSessionHas('success');

        auth()->logout();
        $this->get($complaint->trackingUrl())->assertOk()->assertSee('Selesai')->assertSee('Sudah dipasang tanda lantai basah');
    }

    public function test_spam_protection_and_inactive_points(): void
    {
        $point = $this->createPoint('ptb', 'depok');
        auth()->logout();

        // Form terlalu cepat dikirim (bot) → ditolak; honeypot → pura-pura berhasil tanpa menyimpan.
        $this->post(route('complaints.public.store', $point->token), $this->payload([BotGuard::TIMESTAMP => Crypt::encryptString((string) time())]))
            ->assertSessionHasErrors('form');
        $this->post(route('complaints.public.store', $point->token), $this->payload([BotGuard::HONEYPOT => 'x']))->assertSessionHas('sent', '-');
        $this->post(route('complaints.public.store', $point->token), $this->payload(['description' => 'buka https://spam.example']))->assertSessionHasErrors('description');
        $this->assertSame(0, Complaint::count());

        // Titik nonaktif / paket tanpa fitur → form tidak tersedia.
        $point->update(['is_active' => false]);
        $this->get(route('complaints.public.show', $point->token))->assertOk()->assertSee('QR ini sedang tidak aktif');
        $point->update(['is_active' => true]);

        $this->subscribe('PROFESSIONAL');
        $this->get(route('complaints.public.show', $point->token))->assertOk()->assertSee('QR ini sedang tidak aktif');
        $this->post(route('complaints.public.store', $point->token), $this->payload());
        $this->assertSame(0, Complaint::count());
        $this->get('/lapor/' . str_repeat('a', 32))->assertNotFound();
    }

    public function test_pt_admin_manages_only_own_pt_points(): void
    {
        BranchAccess::flush();
        $this->actingAs($this->u['ptb'])->post(route('complaints.points.store'), ['branch_id' => $this->b['bandung'], 'name' => 'Lobby'])
            ->assertSessionHasErrors('branch_id');

        $bandung = $this->createPoint('holding', 'bandung', 'Lobby Bandung');
        BranchAccess::flush();
        $this->actingAs($this->u['ptb'])->get(route('complaints.points.index'))->assertOk()
            ->assertViewHas('points', fn ($points) => !$points->contains('name', 'Lobby Bandung'));
        $this->actingAs($this->u['ptb'])->post(route('complaints.points.toggle', $bandung->id))->assertNotFound();

        // Karyawan biasa tidak bisa membuka menu keluhan.
        $this->actingAs($this->u['depokStaff'])->get(route('complaints.index'))->assertRedirect();
        $this->actingAs($this->u['depokStaff'])->get(route('complaints.points.index'))->assertRedirect();
    }
}
