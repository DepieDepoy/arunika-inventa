<?php

namespace Tests\Feature;

use App\Models\BackofficeAdmin;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Support\BotGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class EventRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Turnstile memanggil Cloudflare; di tes cukup honeypot & time-trap.
        config(['services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);
    }

    private function openEvent(array $attrs = []): Event
    {
        return Event::create($attrs + [
            'title' => 'HR Expo 2026',
            'venue' => 'JICC Senayan, Hall A',
            'booth' => 'A17',
            'starts_on' => '2026-12-09',
            'ends_on' => '2026-12-10',
            'is_open' => true,
        ]);
    }

    private function payload(array $override = []): array
    {
        return $override + [
            'company_name' => 'PT Contoh Sejahtera',
            'position' => 'HR Manager',
            'name' => 'Sari Wulandari',
            'address' => 'Jl. Sudirman No. 1, Jakarta',
            'email' => 'Sari@Contoh.co.id',
            'phone' => '0812 3456 7890',
            BotGuard::HONEYPOT => '',
            BotGuard::TIMESTAMP => Crypt::encryptString((string) (time() - 30)),
        ];
    }

    public function test_closed_page_when_no_event_is_open(): void
    {
        $this->get('/event')->assertOk()->assertSee('Belum ada event yang dibuka');

        Event::create(['title' => 'Expo April', 'starts_on' => now()->addMonths(4), 'ends_on' => now()->addMonths(4)->addDay(), 'is_open' => false]);
        $this->get('/event')->assertOk()->assertSee('Sampai jumpa')->assertSee('Expo April');
        $this->post('/event', $this->payload())->assertRedirect('/event');
        $this->assertDatabaseCount('event_registrations', 0);
    }

    public function test_visitor_registers_and_duplicate_email_is_rejected(): void
    {
        $event = $this->openEvent();

        $this->get('/event')->assertOk()->assertSee('HR Expo 2026')->assertSee('Booth A17')->assertSee('9–10 Des 2026');
        $this->get('/en/event')->assertOk()->assertSee('Visitor details');

        // Perangkat booth (/event?mode=booth): kembali ke form kosong.
        $this->post('/event', $this->payload(['kiosk' => 1]))->assertRedirect('/event?mode=booth')->assertSessionHas('registered', 'Sari Wulandari');
        $this->assertDatabaseHas('event_registrations', ['event_id' => $event->id, 'email' => 'sari@contoh.co.id']);

        // Email sama (beda huruf besar/kecil) di event yang sama ditolak.
        $this->post('/event', $this->payload(['email' => ' SARI@contoh.co.id ']))->assertSessionHasErrors('email');
        $this->assertDatabaseCount('event_registrations', 1);

        // Email sama di event lain boleh.
        $event->update(['is_open' => false]);
        $this->openEvent(['title' => 'Expo April 2027']);
        $this->post('/event', $this->payload())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('event_registrations', 2);
    }

    public function test_validation_and_bot_protection(): void
    {
        $this->openEvent();

        $this->post('/event', $this->payload(['name' => '', 'phone' => 'abc', 'company_name' => 'https://spam.example']))
            ->assertSessionHasErrors(['name', 'phone', 'company_name']);

        // Dikirim terlalu cepat (bot).
        $this->post('/event', $this->payload([BotGuard::TIMESTAMP => Crypt::encryptString((string) time())]))->assertSessionHasErrors('form');

        // Honeypot terisi: pura-pura berhasil, tidak disimpan.
        $this->post('/event', $this->payload([BotGuard::HONEYPOT => 'x']))->assertSessionHas('registered');
        $this->assertDatabaseCount('event_registrations', 0);
    }

    public function test_backoffice_manages_events_and_lists_registrations(): void
    {
        $admin = BackofficeAdmin::create(['name' => 'Editor', 'email' => 'ed@vasetra.test', 'password' => 'secret-123', 'role' => BackofficeAdmin::ROLE_EDITOR, 'is_active' => true]);
        $this->actingAs($admin, 'backoffice');

        $this->post(route('backoffice.events.store'), ['title' => 'HR Expo 2026', 'venue' => 'JICC', 'booth' => 'A17', 'starts_on' => '2026-12-09', 'ends_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $a = Event::firstWhere('title', 'HR Expo 2026');
        $this->assertFalse($a->is_open);

        $b = Event::create(['title' => 'Expo April', 'starts_on' => '2027-04-10', 'ends_on' => '2027-04-11', 'is_open' => true]);

        // Membuka A otomatis menutup B.
        $this->post(route('backoffice.events.toggle', $a))->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->is_open);
        $this->assertFalse($b->fresh()->is_open);

        EventRegistration::create(['event_id' => $a->id, 'company_name' => 'PT Maju', 'position' => 'HRD', 'name' => 'Budi', 'address' => 'Bandung', 'email' => 'budi@maju.id', 'phone' => '0811']);
        EventRegistration::create(['event_id' => $b->id, 'company_name' => 'PT Lain', 'position' => 'GA', 'name' => 'Dewi', 'address' => 'Surabaya', 'email' => 'dewi@lain.id', 'phone' => '0822']);

        $this->get(route('backoffice.events.index'))->assertOk()->assertSee('HR Expo 2026');
        $this->get(route('backoffice.events.registrations', ['event' => $a->id]))->assertOk()->assertSee('Budi')->assertDontSee('dewi@lain.id');
        $this->get(route('backoffice.events.registrations', ['q' => 'surabaya']))->assertOk()->assertSee('Dewi')->assertDontSee('budi@maju.id');
        $this->get(route('backoffice.events.export', ['event' => $a->id]))->assertOk();

        // Email yang sama di 2 event: muncul dua baris saat dicari per email, dengan penanda.
        EventRegistration::create(['event_id' => $b->id, 'company_name' => 'PT Maju', 'position' => 'HRD', 'name' => 'Budi', 'address' => 'Bandung', 'email' => 'budi@maju.id', 'phone' => '0811']);
        $this->get(route('backoffice.events.registrations', ['q' => 'budi@maju.id']))->assertOk()
            ->assertSee('ikut 2 event')->assertSee('HR Expo 2026')->assertSee('Expo April');

        // Event yang punya pendaftar tidak bisa dihapus.
        $this->post(route('backoffice.events.destroy', $a))->assertSessionHasErrors('event');
        $this->assertDatabaseHas('events', ['id' => $a->id]);

        $this->post(route('backoffice.events.update', $a), ['title' => 'HR Expo 2026 (Jakarta)', 'starts_on' => '2026-12-09', 'ends_on' => '2026-12-08'])->assertSessionHasErrors('ends_on');
    }
}
