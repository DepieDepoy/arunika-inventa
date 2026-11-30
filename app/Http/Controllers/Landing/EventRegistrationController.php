<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Support\BotGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Form pendaftaran pengunjung booth di /event (ID) dan /en/event (EN).
 * Event yang tampil = event yang dibuka dari Backoffice > Event.
 * Bila tidak ada yang dibuka, tampil halaman "belum tersedia".
 */
class EventRegistrationController extends Controller
{
    public function show(string $locale = 'id'): View
    {
        $locale = $locale === 'en' ? 'en' : 'id';
        App::setLocale($locale);

        $event = Event::current();

        return view('landing.event', [
            'locale' => $locale,
            'event' => $event,
            'upcoming' => $event ? null : Event::upcoming(),
        ]);
    }

    public function store(Request $request, string $locale = 'id'): RedirectResponse
    {
        $en = $locale === 'en';
        $back = route($en ? 'event.show.en' : 'event.show');

        $event = Event::current();
        if (!$event) {
            return redirect($back);
        }

        // Honeypot: bot mengisi semua kolom -> pura-pura berhasil.
        if (filled($request->input(BotGuard::HONEYPOT))) {
            return redirect($back)->with('registered', '');
        }

        if ($botError = BotGuard::check($request, 'event')) {
            return redirect($back)->withErrors(['form' => $en ? $botError : 'Verifikasi gagal atau form kedaluwarsa. Muat ulang halaman lalu coba lagi.'])->withInput();
        }

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'phone' => trim((string) $request->input('phone')),
        ]);

        $noLink = 'not_regex:/(https?:|www\.|:\/\/)/i';
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150', $noLink],
            'position' => ['required', 'string', 'max:100', $noLink],
            'name' => ['required', 'string', 'max:120', 'regex:/^[\p{L}\p{M}\s.,\'\-]+$/u', $noLink],
            'address' => ['required', 'string', 'max:500', $noLink],
            'email' => [
                'required', 'max:191',
                app()->isProduction() ? 'email:rfc,dns' : 'email',
                Rule::unique('event_registrations', 'email')->where('event_id', $event->id),
            ],
            'phone' => ['required', 'string', 'min:8', 'max:30', 'regex:/^\+?[0-9\s\-().]+$/'],
        ], $this->messages($en));

        try {
            $registration = EventRegistration::create($data + [
                'event_id' => $event->id,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Dua kiriman bersamaan dengan email sama.
            return redirect($back)->withErrors(['email' => $this->messages($en)['email.unique']])->withInput();
        }

        return redirect($back)->with('registered', $registration->name);
    }

    private function messages(bool $en): array
    {
        $req = $en ? 'This field is required.' : 'Wajib diisi.';
        $link = $en ? 'Links are not allowed.' : 'Tidak boleh berisi link.';

        return [
            'required' => $req,
            'not_regex' => $link,
            'max' => $en ? 'Too long (max :max characters).' : 'Terlalu panjang (maks. :max karakter).',
            'name.regex' => $en ? 'Name may only contain letters, spaces, and . , \' -' : 'Nama hanya boleh berisi huruf, spasi, dan . , \' -',
            'email.email' => $en ? 'Please enter a valid email address.' : 'Format email tidak valid. Periksa kembali penulisannya.',
            'email.unique' => $en ? 'This email is already registered for this event.' : 'Email ini sudah terdaftar di event ini.',
            'phone.regex' => $en ? 'Phone number may only contain digits, spaces, + and -.' : 'No. telepon hanya boleh berisi angka, spasi, + dan -.',
            'phone.min' => $en ? 'Phone number is too short.' : 'No. telepon terlalu pendek.',
        ];
    }
}
