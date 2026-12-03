<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Services\Backoffice\BackofficeAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Backoffice > Event > Check-in: tim booth memindai QR tiket pengunjung lewat kamera HP / laptop
 * (atau mengetik kodenya), lalu memberi label lead (Hot/Warm/Cold) & catatan sales.
 * Juga poster QR /event untuk dicetak di booth. Untuk semua pegawai backoffice.
 */
class EventCheckinController extends Controller
{
    public function index(Request $request): View
    {
        $events = Event::query()->orderByDesc('is_open')->orderByDesc('starts_on')->orderByDesc('id')->get(['id', 'title', 'is_open', 'starts_on']);
        $event = $events->firstWhere('id', $request->integer('event')) ?? $events->first();

        return view('backoffice.events.checkin', [
            'events' => $events,
            'event' => $event,
            'stats' => $event ? $this->stats($event->id) : null,
            'recent' => $event ? $this->recent($event->id) : collect(),
        ]);
    }

    /** Hasil scan / ketik kode: langsung check-in bila belum. */
    public function scan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:300'],
            'event_id' => ['nullable', 'integer'],
        ]);

        $r = EventRegistration::findByScan($data['code']);

        if (!$r) {
            return response()->json(['ok' => false, 'message' => 'Tiket tidak ditemukan. Periksa QR / kode tiket.'], 404);
        }

        $r->load('event:id,title', 'checkedInBy:id,name', 'leadBy:id,name');

        if (!empty($data['event_id']) && (int) $data['event_id'] !== (int) $r->event_id) {
            return response()->json([
                'ok' => false,
                'message' => 'Tiket ini untuk event lain: ' . $r->event?->title . '.',
                'registration' => $this->present($r),
            ], 409);
        }

        $already = (bool) $r->checked_in_at;

        if (!$already) {
            $r->forceFill(['checked_in_at' => now(), 'checked_in_by' => auth('backoffice')->id()])->save();
            $r->load('checkedInBy:id,name');
        }

        return response()->json([
            'ok' => true,
            'status' => $already ? 'already' : 'checked_in',
            'registration' => $this->present($r),
            'stats' => $this->stats($r->event_id),
        ]);
    }

    /** Batalkan check-in (salah scan). */
    public function undo(EventRegistration $registration): JsonResponse
    {
        $registration->forceFill(['checked_in_at' => null, 'checked_in_by' => null])->save();

        BackofficeAudit::log('event.checkin_undone', "Membatalkan check-in {$registration->ticket_code} ({$registration->name}) event #{$registration->event_id}");

        return response()->json([
            'ok' => true,
            'registration' => $this->present($registration->load('event:id,title', 'leadBy:id,name')),
            'stats' => $this->stats($registration->event_id),
        ]);
    }

    /** Label lead & catatan sales. */
    public function lead(Request $request, EventRegistration $registration): JsonResponse
    {
        $data = $request->validate([
            'lead_status' => ['nullable', Rule::in(array_keys(EventRegistration::LEADS))],
            'sales_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $registration->forceFill([
            'lead_status' => $data['lead_status'] ?? null,
            'sales_note' => isset($data['sales_note']) ? trim($data['sales_note']) ?: null : null,
            'lead_by' => auth('backoffice')->id(),
            'lead_at' => now(),
        ])->save();

        return response()->json([
            'ok' => true,
            'registration' => $this->present($registration->load('event:id,title', 'checkedInBy:id,name', 'leadBy:id,name')),
        ]);
    }

    /** Poster QR ke form /event untuk dicetak & dipasang di booth. */
    public function poster(Event $event): View
    {
        return view('backoffice.events.poster', ['event' => $event]);
    }

    private function stats(int $eventId): array
    {
        $base = EventRegistration::query()->where('event_id', $eventId);

        return [
            'total' => (clone $base)->count(),
            'checked' => (clone $base)->whereNotNull('checked_in_at')->count(),
            'hot' => (clone $base)->where('lead_status', 'hot')->count(),
        ];
    }

    private function recent(int $eventId)
    {
        return EventRegistration::query()
            ->with('checkedInBy:id,name')
            ->where('event_id', $eventId)
            ->whereNotNull('checked_in_at')
            ->latest('checked_in_at')
            ->limit(15)
            ->get();
    }

    private function present(EventRegistration $r): array
    {
        return [
            'id' => $r->id,
            'ticket_code' => $r->ticket_code,
            'name' => $r->name,
            'position' => $r->position,
            'company_name' => $r->company_name,
            'email' => $r->email,
            'phone' => $r->phone,
            'event' => $r->event?->title,
            'registered_at' => $r->created_at?->format('d/m/Y H:i'),
            'checked_in_at' => $r->checked_in_at?->format('d/m/Y H:i'),
            'checked_in_by' => $r->checkedInBy?->name,
            'lead_status' => $r->lead_status,
            'sales_note' => $r->sales_note,
            'lead_by' => $r->leadBy?->name,
            'urls' => [
                'undo' => route('backoffice.events.checkin.undo', $r->id),
                'lead' => route('backoffice.events.checkin.lead', $r->id),
            ],
        ];
    }
}
