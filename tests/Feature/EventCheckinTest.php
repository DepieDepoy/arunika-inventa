<?php

namespace Tests\Feature;

use App\Models\BackofficeAdmin;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Notifications\EventTicketNotification;
use App\Support\BotGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Alur QR event: scan poster -> isi form di HP -> tiket QR (+ email) -> tim scan di Backoffice > Check-in.
 */
class EventCheckinTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;
    private BackofficeAdmin $staff;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null, 'backoffice.two_factor_required' => false]);

        $this->event = Event::create(['title' => 'HR Expo 2026', 'venue' => 'JICC', 'booth' => 'A17', 'starts_on' => '2026-12-09', 'ends_on' => '2026-12-10', 'is_open' => true]);
        $this->staff = BackofficeAdmin::create([
            'name' => 'Andi Booth', 'email' => Str::random(8) . '@vasetra.test', 'password' => 'secret-Pass1',
            'role' => BackofficeAdmin::ROLE_SUPER, 'is_active' => true,
        ]);
    }

    private function register(array $override = [])
    {
        return $this->post('/event', $override + [
            'company_name' => 'PT Contoh Sejahtera', 'position' => 'HR Manager', 'name' => 'Sari Wulandari',
            'address' => 'Jl. Sudirman No. 1, Jakarta', 'email' => 'sari@contoh.co.id', 'phone' => '0812 3456 7890',
            BotGuard::HONEYPOT => '', BotGuard::TIMESTAMP => Crypt::encryptString((string) (time() - 30)),
        ]);
    }

    public function test_visitor_gets_qr_ticket_page_and_email(): void
    {
        Notification::fake();

        $res = $this->register();
        $r = EventRegistration::firstOrFail();

        $this->assertMatchesRegularExpression('/^EV-[A-HJ-NP-Z2-9]{5}$/', $r->ticket_code);
        $res->assertRedirect(route('event.ticket', $r->ticket_token));

        $this->get(route('event.ticket', $r->ticket_token))->assertOk()
            ->assertSee($r->ticket_code)->assertSee('Sari Wulandari')->assertSee('Tunjukkan QR ini');
        $this->get(route('event.ticket.en', $r->ticket_token))->assertOk()->assertSee('Show this QR');
        $this->get('/event/tiket/' . Str::random(32))->assertNotFound();

        Notification::assertSentOnDemand(EventTicketNotification::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'sari@contoh.co.id');

        // Daftar ulang dengan email sama: ditolak, tiket dikirim ulang.
        // (callback afterResponse menumpuk antar-request di tes, jadi cukup cek pesannya)
        $this->register()->assertSessionHasErrors(['email' => 'Email ini sudah terdaftar di event ini. Tiket sudah kami kirim ulang ke email tersebut.']);

        // Mode perangkat booth tetap kembali ke form kosong.
        $this->register(['email' => 'budi@contoh.co.id', 'name' => 'Budi', 'kiosk' => 1])
            ->assertRedirect('/event?mode=booth')->assertSessionHas('registered', 'Budi')->assertSessionHas('ticket_code');
        $this->get('/event?mode=booth')->assertOk()->assertSee('Budi');   // layar berhasil
        $this->get('/event?mode=booth')->assertOk()->assertSee('name="kiosk"', false);
        $this->get('/event')->assertOk()->assertDontSee('name="kiosk"', false);
    }

    public function test_staff_scans_ticket_marks_lead_and_exports(): void
    {
        $r = EventRegistration::create(['event_id' => $this->event->id, 'company_name' => 'PT A', 'position' => 'HRD', 'name' => 'Sari', 'address' => 'Jkt', 'email' => 's@a.co', 'phone' => '0812']);
        $other = Event::create(['title' => 'Expo Lain', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-02']);
        $r2 = EventRegistration::create(['event_id' => $other->id, 'company_name' => 'PT B', 'position' => 'GA', 'name' => 'Budi', 'address' => 'Bdg', 'email' => 'b@b.co', 'phone' => '0813']);

        $as = $this->actingAs($this->staff, 'backoffice');
        $as->get(route('backoffice.events.checkin', ['event' => $this->event->id]))->assertOk()->assertSee('Scan pakai kamera');
        $as->get(route('backoffice.events.poster', $this->event->id))->assertOk()->assertSee('Scan untuk daftar', false);

        $scan = fn ($code) => $as->postJson(route('backoffice.events.checkin.scan'), ['code' => $code, 'event_id' => $this->event->id]);

        // Isi QR = URL tiket.
        $scan($r->ticketUrl())->assertOk()->assertJson(['ok' => true, 'status' => 'checked_in', 'registration' => ['name' => 'Sari', 'checked_in_by' => 'Andi Booth'], 'stats' => ['checked' => 1, 'total' => 1]]);
        $this->assertNotNull($r->fresh()->checked_in_at);

        // Scan kedua / ketik kode (huruf kecil, tanpa strip) -> sudah check-in.
        $scan(strtolower(str_replace('-', '', $r->ticket_code)))->assertOk()->assertJson(['status' => 'already']);

        // Tiket event lain & kode salah.
        $scan($r2->ticket_code)->assertStatus(409)->assertJson(['ok' => false]);
        $scan('EV-ZZZZZ')->assertNotFound();

        // Label lead & catatan sales.
        $as->postJson(route('backoffice.events.checkin.lead', $r->id), ['lead_status' => 'hot', 'sales_note' => 'Minat Enterprise, 300 aset'])
            ->assertOk()->assertJson(['registration' => ['lead_status' => 'hot', 'lead_by' => 'Andi Booth']]);
        $as->postJson(route('backoffice.events.checkin.lead', $r->id), ['lead_status' => 'panas']);
        $this->assertSame('hot', $r->fresh()->lead_status);

        $as->get(route('backoffice.events.registrations', ['event' => $this->event->id, 'status' => 'hadir', 'lead' => 'hot']))
            ->assertOk()->assertSee('Sari')->assertSee('Minat Enterprise');
        $as->get(route('backoffice.events.registrations', ['event' => $this->event->id, 'status' => 'belum']))
            ->assertOk()->assertDontSee('Minat Enterprise');
        $as->get(route('backoffice.events.export', ['event' => $this->event->id]))->assertOk();

        // Batalkan check-in (dipulihkan lagi di bawah untuk tes undian).
        $as->postJson(route('backoffice.events.checkin.undo', $r->id))->assertOk()->assertJson(['stats' => ['checked' => 0]]);
        $this->assertNull($r->fresh()->checked_in_at);
    }

    public function test_draw_picks_checked_in_visitor_once(): void
    {
        $regs = collect(range(1, 3))->map(fn ($i) => EventRegistration::create([
            'event_id' => $this->event->id, 'company_name' => "PT {$i}", 'position' => 'HRD', 'name' => "Peserta {$i}",
            'address' => 'Jkt', 'email' => "p{$i}@a.co", 'phone' => '0812',
        ]));
        // Hanya 2 yang check-in.
        $regs[0]->forceFill(['checked_in_at' => now()])->save();
        $regs[1]->forceFill(['checked_in_at' => now()])->save();

        $as = $this->actingAs($this->staff, 'backoffice');
        $as->get(route('backoffice.events.draw', ['event' => $this->event->id]))->assertOk()->assertSee('Undian Doorprize');

        $roll = fn (array $extra = []) => $as->postJson(route('backoffice.events.draw.roll'), $extra + ['event_id' => $this->event->id, 'prize' => 'Voucher 500rb']);

        $as->getJson(route('backoffice.events.draw.names', ['event_id' => $this->event->id]))->assertOk()->assertJsonCount(2, 'names');
        $as->getJson(route('backoffice.events.draw.names', ['event_id' => $this->event->id, 'include_all' => 1]))->assertOk()->assertJsonCount(3, 'names');

        $first = $roll()->assertOk()->assertJson(['ok' => true, 'winner' => ['prize' => 'Voucher 500rb', 'pool_size' => 2]])->json('winner');
        $this->assertContains($first['name'], ['Peserta 1', 'Peserta 2']);

        $second = $roll()->assertOk()->assertJson(['winner' => ['pool_size' => 1]])->json('winner');
        $this->assertNotSame($first['name'], $second['name']);

        // Yang check-in habis -> tidak bisa; ikutkan semua -> peserta 3.
        $roll()->assertStatus(422)->assertJson(['ok' => false]);
        $roll(['include_all' => true])->assertOk()->assertJson(['winner' => ['name' => 'Peserta 3']]);
        $roll(['include_all' => true])->assertStatus(422);

        // Hanguskan & pulihkan.
        $draw = \App\Models\EventDraw::first();
        $as->postJson(route('backoffice.events.draw.void', $draw->id))->assertOk()->assertJson(['winner' => ['status' => 'void']]);
        $as->postJson(route('backoffice.events.draw.void', $draw->id))->assertOk()->assertJson(['winner' => ['status' => 'won']]);

        $as->get(route('backoffice.events.registrations', ['event' => $this->event->id]))->assertOk()->assertSee('Voucher 500rb');
        $as->get(route('backoffice.events.export', ['event' => $this->event->id]))->assertOk();
        $as->get(route('backoffice.events.draw.export', ['event' => $this->event->id]))->assertOk()
            ->assertHeader('content-disposition');
    }
}
