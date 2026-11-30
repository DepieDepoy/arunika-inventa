<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Services\Backoffice\BackofficeAudit;
use App\Services\Reports\SpreadsheetExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Backoffice > Event: kelola event pameran (judul, lokasi, booth, tanggal),
 * buka/tutup pendaftaran di /event, dan pantau pendaftar.
 */
class EventController extends Controller
{
    public function index(): View
    {
        return view('backoffice.events.index', [
            'events' => Event::query()->withCount('registrations')->orderByDesc('is_open')->orderByDesc('starts_on')->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = Event::create($this->validated($request) + ['created_by' => auth('backoffice')->id()]);

        BackofficeAudit::log('event.created', "Membuat event #{$event->id} ({$event->title})");

        return back()->with('success', "Event \"{$event->title}\" dibuat. Klik \"Buka pendaftaran\" agar tampil di /event.");
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $event->update($this->validated($request, $event));

        BackofficeAudit::log('event.updated', "Mengubah event #{$event->id} ({$event->title})");

        return back()->with('success', 'Event diperbarui.');
    }

    /** Buka pendaftaran (event lain otomatis ditutup) atau tutup. */
    public function toggle(Event $event): RedirectResponse
    {
        $open = !$event->is_open;

        DB::transaction(function () use ($event, $open) {
            if ($open) {
                Event::query()->where('id', '!=', $event->id)->where('is_open', true)->update(['is_open' => false]);
            }
            $event->forceFill(['is_open' => $open])->save();
        });

        BackofficeAudit::log($open ? 'event.opened' : 'event.closed', ($open ? 'Membuka' : 'Menutup') . " pendaftaran event #{$event->id} ({$event->title})");

        return back()->with('success', $open
            ? "Pendaftaran \"{$event->title}\" DIBUKA. Form tampil di " . route('event.show')
            : "Pendaftaran \"{$event->title}\" ditutup. /event menampilkan halaman belum tersedia.");
    }

    public function destroy(Event $event): RedirectResponse
    {
        if ($event->registrations()->exists()) {
            return back()->withErrors(['event' => 'Event yang sudah punya pendaftar tidak bisa dihapus. Tutup saja pendaftarannya.']);
        }

        $event->delete();
        BackofficeAudit::log('event.deleted', "Menghapus event #{$event->id} ({$event->title})");

        return back()->with('success', 'Event dihapus.');
    }

    public function registrations(Request $request): View
    {
        $filters = $this->filters($request);
        $registrations = $this->query($filters)->with('event:id,title')->latest('id')->paginate(25)->withQueryString();

        // Email yang sama boleh ikut beberapa event: hitung jumlah event per email di halaman ini.
        $eventsPerEmail = EventRegistration::query()
            ->whereIn('email', $registrations->pluck('email')->unique())
            ->selectRaw('email, COUNT(DISTINCT event_id) as n')
            ->groupBy('email')
            ->pluck('n', 'email');

        return view('backoffice.events.registrations', [
            'registrations' => $registrations,
            'eventsPerEmail' => $eventsPerEmail,
            'events' => Event::query()->withCount('registrations')->orderByDesc('starts_on')->orderByDesc('id')->get(['id', 'title', 'starts_on', 'is_open']),
            'filters' => $filters,
            'total' => EventRegistration::count(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $rows = $this->query($filters)->with('event:id,title')->latest('id')->limit(20000)->get();
        $event = $filters['event'] ? Event::find($filters['event']) : null;

        $excel = new SpreadsheetExporter('Vasetra Backoffice', auth('backoffice')->user()?->name);
        $excel->table('Pendaftar', 'Pendaftar Event' . ($event ? ' · ' . $event->title : ''), [
            ['label' => 'Waktu daftar', 'type' => 'datetime', 'width' => 18, 'value' => fn ($r) => $r->created_at],
            ['label' => 'Event', 'width' => 24, 'value' => fn ($r) => $r->event?->title],
            ['key' => 'company_name', 'label' => 'Nama Perusahaan', 'width' => 30],
            ['key' => 'position', 'label' => 'Posisi / Jabatan', 'width' => 22],
            ['key' => 'name', 'label' => 'Nama', 'width' => 24],
            ['key' => 'address', 'label' => 'Alamat', 'width' => 40],
            ['key' => 'email', 'label' => 'Email', 'width' => 30],
            ['key' => 'phone', 'label' => 'No. Telp', 'width' => 18],
        ], $rows, ($filters['q'] !== '' ? 'Pencarian "' . $filters['q'] . '" · ' : '') . $rows->count() . ' pendaftar');

        BackofficeAudit::log('event.exported', 'Export pendaftar event' . ($event ? " ({$event->title})" : ' (semua event)') . ": {$rows->count()} baris");

        return $excel->download('Vasetra-Pendaftar-Event-' . now()->format('Ymd-His'));
    }

    public function destroyRegistration(EventRegistration $registration): RedirectResponse
    {
        $registration->delete();
        BackofficeAudit::log('event.registration_deleted', "Menghapus pendaftar #{$registration->id} ({$registration->email}) dari event #{$registration->event_id}");

        return back()->with('success', 'Data pendaftar dihapus.');
    }

    private function validated(Request $request, ?Event $event = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'venue' => ['nullable', 'string', 'max:200'],
            'booth' => ['nullable', 'string', 'max:100'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
        ], [
            'title.required' => 'Judul event wajib diisi.',
            'starts_on.required' => 'Tanggal mulai wajib diisi.',
            'ends_on.required' => 'Tanggal selesai wajib diisi.',
            'ends_on.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);
    }

    private function filters(Request $request): array
    {
        return [
            'event' => $request->integer('event') ?: null,
            'q' => trim((string) $request->query('q', '')),
        ];
    }

    private function query(array $filters): Builder
    {
        return EventRegistration::query()
            ->when($filters['event'], fn ($q, $id) => $q->where('event_id', $id))
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)
                    ->orWhere('company_name', 'like', $like)
                    ->orWhere('position', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('address', 'like', $like));
            });
    }
}
