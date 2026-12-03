<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventDraw;
use App\Models\EventRegistration;
use App\Services\Backoffice\BackofficeAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Backoffice > Undian: layar undian doorprize untuk ditayangkan di TV / laptop booth.
 * Pemenang diacak di server (random_int) dari pendaftar yang sudah check-in
 * (opsional: semua pendaftar). Satu orang hanya bisa diundi sekali per event.
 */
class EventDrawController extends Controller
{
    public function index(Request $request): View
    {
        $events = Event::query()->orderByDesc('is_open')->orderByDesc('starts_on')->orderByDesc('id')->get(['id', 'title', 'is_open', 'booth', 'starts_on']);
        $event = $events->firstWhere('id', $request->integer('event')) ?? $events->first();

        return view('backoffice.events.draw', [
            'events' => $events,
            'event' => $event,
            'winners' => $event ? $this->winners($event->id) : [],
            'pool' => $event ? $this->poolCounts($event->id) : ['checked' => 0, 'all' => 0],
            'prizes' => $event ? EventDraw::query()->where('event_id', $event->id)->distinct()->orderBy('prize')->pluck('prize') : collect(),
        ]);
    }

    /** Undi satu pemenang. */
    public function roll(Request $request): JsonResponse
    {
        $data = $request->validate([
            'event_id' => ['required', 'integer', 'exists:events,id'],
            'prize' => ['required', 'string', 'max:150'],
            'include_all' => ['nullable', 'boolean'],
        ], [
            'prize.required' => 'Isi nama hadiah dulu.',
        ]);

        $includeAll = (bool) ($data['include_all'] ?? false);

        $draw = DB::transaction(function () use ($data, $includeAll) {
            // Kunci baris event agar dua layar tidak mengundi orang yang sama bersamaan.
            Event::query()->whereKey($data['event_id'])->lockForUpdate()->first();

            $ids = $this->pool((int) $data['event_id'], $includeAll)->pluck('id')->all();

            if (!$ids) {
                return null;
            }

            return EventDraw::create([
                'event_id' => $data['event_id'],
                'event_registration_id' => $ids[random_int(0, count($ids) - 1)],
                'prize' => trim($data['prize']),
                'status' => 'won',
                'pool_size' => count($ids),
                'drawn_by' => auth('backoffice')->id(),
            ]);
        });

        if (!$draw) {
            return response()->json([
                'ok' => false,
                'message' => $includeAll
                    ? 'Tidak ada peserta tersisa: semua pendaftar sudah pernah diundi.'
                    : 'Tidak ada peserta: belum ada yang check-in atau semua sudah diundi. Centang "Ikutkan yang belum check-in" bila perlu.',
            ], 422);
        }

        $draw->load('registration', 'drawnBy:id,name');

        BackofficeAudit::log('event.draw', "Undian \"{$draw->prize}\" event #{$draw->event_id}: {$draw->registration->name} ({$draw->registration->ticket_code}) dari {$draw->pool_size} peserta");

        // Nama-nama untuk animasi gulungan (acak, termasuk pemenang di akhir).
        $reel = $this->pool((int) $data['event_id'], $includeAll)
            ->inRandomOrder()->limit(40)->get(['name', 'company_name'])
            ->map(fn ($r) => ['name' => $r->name, 'company' => $r->company_name])->all();

        return response()->json([
            'ok' => true,
            'winner' => $this->present($draw),
            'reel' => $reel,
            'pool' => $this->poolCounts((int) $data['event_id']),
        ]);
    }

    /** Nama peserta untuk gulungan mode manual (berputar sampai tombol Berhenti ditekan). */
    public function names(Request $request): JsonResponse
    {
        $eventId = $request->integer('event_id');
        $includeAll = $request->boolean('include_all');

        $names = $this->pool($eventId, $includeAll)
            ->inRandomOrder()->limit(300)->get(['name', 'company_name'])
            ->map(fn ($r) => ['name' => $r->name, 'company' => $r->company_name])->all();

        return response()->json(['ok' => true, 'names' => $names, 'pool' => $this->poolCounts($eventId)]);
    }

    /** Laporan pemenang ke Excel. */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $event = Event::query()->findOrFail($request->integer('event'));
        $rows = EventDraw::query()->with('registration', 'drawnBy:id,name')->where('event_id', $event->id)->orderBy('id')->get();

        $excel = new \App\Services\Reports\SpreadsheetExporter('Vasetra Backoffice', auth('backoffice')->user()?->name);
        $excel->table('Pemenang', 'Pemenang Undian · ' . $event->title, [
            ['label' => 'No', 'width' => 6, 'value' => fn ($d) => $rows->search($d) + 1],
            ['label' => 'Waktu undian', 'type' => 'datetime', 'width' => 18, 'value' => fn ($d) => $d->created_at],
            ['key' => 'prize', 'label' => 'Hadiah', 'width' => 28],
            ['label' => 'Status', 'width' => 12, 'value' => fn ($d) => $d->status === 'void' ? 'Hangus' : 'Menang'],
            ['label' => 'Nama', 'width' => 24, 'value' => fn ($d) => $d->registration?->name],
            ['label' => 'Perusahaan', 'width' => 30, 'value' => fn ($d) => $d->registration?->company_name],
            ['label' => 'Jabatan', 'width' => 20, 'value' => fn ($d) => $d->registration?->position],
            ['label' => 'Email', 'width' => 28, 'value' => fn ($d) => $d->registration?->email],
            ['label' => 'No. Telp', 'width' => 18, 'value' => fn ($d) => $d->registration?->phone],
            ['label' => 'Kode tiket', 'width' => 12, 'value' => fn ($d) => $d->registration?->ticket_code],
            ['label' => 'Jumlah peserta saat diundi', 'width' => 14, 'value' => fn ($d) => $d->pool_size],
            ['label' => 'Diundi oleh', 'width' => 18, 'value' => fn ($d) => $d->drawnBy?->name],
        ], $rows, $rows->where('status', 'won')->count() . ' pemenang · ' . $rows->where('status', 'void')->count() . ' hangus');

        BackofficeAudit::log('event.draw_exported', "Export pemenang undian event #{$event->id} ({$event->title})");

        return $excel->download('Vasetra-Pemenang-Undian-' . now()->format('Ymd-His'));
    }

    /** Hanguskan (pemenang tidak ada di tempat) -> hadiah bisa diundi ulang, orang ini tidak ikut lagi. */
    public function void(EventDraw $draw): JsonResponse
    {
        $draw->update(['status' => $draw->status === 'void' ? 'won' : 'void']);
        $draw->load('registration', 'drawnBy:id,name');

        BackofficeAudit::log('event.draw_' . $draw->status, ($draw->status === 'void' ? 'Menghanguskan' : 'Memulihkan') . " pemenang \"{$draw->prize}\": {$draw->registration->name} (event #{$draw->event_id})");

        return response()->json(['ok' => true, 'winner' => $this->present($draw)]);
    }

    /** Peserta yang masih bisa diundi. */
    private function pool(int $eventId, bool $includeAll): Builder
    {
        return EventRegistration::query()
            ->where('event_id', $eventId)
            ->when(!$includeAll, fn ($q) => $q->whereNotNull('checked_in_at'))
            ->whereNotIn('id', EventDraw::query()->where('event_id', $eventId)->select('event_registration_id'));
    }

    private function poolCounts(int $eventId): array
    {
        return [
            'checked' => $this->pool($eventId, false)->count(),
            'all' => $this->pool($eventId, true)->count(),
        ];
    }

    private function winners(int $eventId): array
    {
        return EventDraw::query()->with('registration', 'drawnBy:id,name')
            ->where('event_id', $eventId)->latest('id')->get()
            ->map(fn ($d) => $this->present($d))->all();
    }

    private function present(EventDraw $d): array
    {
        return [
            'id' => $d->id,
            'prize' => $d->prize,
            'status' => $d->status,
            'name' => $d->registration?->name,
            'company' => $d->registration?->company_name,
            'position' => $d->registration?->position,
            'ticket_code' => $d->registration?->ticket_code,
            'pool_size' => $d->pool_size,
            'drawn_by' => $d->drawnBy?->name,
            'time' => $d->created_at?->format('H:i'),
            'void_url' => route('backoffice.events.draw.void', $d->id),
        ];
    }
}
