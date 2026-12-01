<?php

namespace App\Http\Controllers\Api\V1\Maintenance;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\MaintenanceChecklist;
use App\Models\MaintenanceRequest;
use App\Services\Maintenance\ChecklistService;
use App\Services\Maintenance\MaintenanceConfirmationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Konfirmasi pelapor untuk aplikasi mobile (fitur Enterprise `maintenance_confirmation`).
 */
class MaintenanceConfirmationController extends ApiController
{
    public function __construct(
        protected MaintenanceConfirmationService $confirmations,
        protected ChecklistService $checklists
    ) {
    }

    /** GET /maintenance-confirmations?tab=pending|history */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $history = $request->query('tab') === 'history';

        $items = MaintenanceRequest::query()
            ->where('company_id', $user->company_id)
            ->where('requested_by', $user->id)
            ->where('status', 'completed')
            ->when($history,
                fn ($q) => $q->whereIn('confirmation_status', ['confirmed', 'auto_confirmed', 'rejected'])->latest('confirmed_at'),
                fn ($q) => $q->where('confirmation_status', 'pending')->orderBy('confirmation_due_at'))
            ->with(['asset:id,asset_name,asset_code', 'handler:id,name', 'confirmer:id,name', 'maintenance.photos', 'followUps:id,follow_up_of_id,status'])
            ->paginate($this->perPage($request));

        $checklists = MaintenanceChecklist::query()
            ->whereIn('maintenance_request_id', collect($items->items())->pluck('id'))
            ->with('answers', 'filler:id,name')
            ->get()
            ->keyBy('maintenance_request_id');

        $response = $this->paginated('requests', $items, fn (MaintenanceRequest $r) => [
            'id' => $r->id,
            'request_type' => $r->request_type,
            'description' => $r->description,
            'asset' => $r->asset ? ['id' => $r->asset->id, 'code' => $r->asset->asset_code, 'name' => $r->asset->asset_name] : null,
            'handler' => $r->handler?->name,
            'completed_at' => $this->dateTime($r->completed_at),
            'action_taken' => $r->maintenance?->action_taken,
            'after_photos' => $r->maintenance
                ? $r->maintenance->photos->where('photo_type', 'after')->map(fn ($p) => asset('storage/' . $p->file_path))->values()
                : [],
            'checklist_result' => $this->checklists->presentResult($checklists[$r->id] ?? null),
            'confirmation' => [
                'status' => $r->confirmation_status,
                'status_label' => __(MaintenanceRequest::CONFIRMATION_LABELS[$r->confirmation_status] ?? (string) $r->confirmation_status),
                'due_at' => $this->dateTime($r->confirmation_due_at),
                'confirmed_at' => $this->dateTime($r->confirmed_at),
                'confirmed_by' => $r->confirmer?->name,
                'note' => $r->confirmation_note,
            ],
            'can_confirm' => $r->awaitingConfirmation(),
            'follow_up_ids' => $r->followUps->pluck('id')->values(),
        ]);

        $payload = $response->getData(true);
        $payload['data']['pending_count'] = $this->confirmations->pendingCountFor($user);
        $payload['data']['required'] = $this->confirmations->enabledFor((int) $user->company_id);

        return response()->json($payload);
    }

    /** POST /maintenance-confirmations/{id}/confirm */
    public function confirm(Request $request, int $id): JsonResponse
    {
        try {
            $this->confirmations->confirm($this->find($request, $id), $request->user());
        } catch (ValidationException $e) {
            return $this->fail(collect($e->errors())->flatten()->first(), 'ALREADY_CONFIRMED', 422, $e->errors());
        }

        return $this->ok(['confirmation_status' => 'confirmed'], __('Terima kasih, hasil pekerjaan telah dikonfirmasi.'));
    }

    /** POST /maintenance-confirmations/{id}/reject  body: note (wajib, min 5) */
    public function reject(Request $request, int $id): JsonResponse
    {
        $note = (string) $request->validate(
            ['note' => ['required', 'string', 'min:5', 'max:1000']],
            ['note.required' => __('Jelaskan apa yang belum beres (minimal 5 karakter).'), 'note.min' => __('Jelaskan apa yang belum beres (minimal 5 karakter).')]
        )['note'];

        try {
            $followUp = $this->confirmations->reject($this->find($request, $id), $request->user(), $note);
        } catch (ValidationException $e) {
            return $this->fail(collect($e->errors())->flatten()->first(), 'ALREADY_CONFIRMED', 422, $e->errors());
        }

        $created = (int) $followUp->follow_up_of_id === $id;

        return $this->ok([
            'confirmation_status' => 'rejected',
            'follow_up_request_id' => $followUp->id,
            'follow_up_created' => $created,
        ], $created
            ? __('Komplain tercatat. Request lanjutan #:p1 dibuat dan tim maintenance sudah diberi tahu.', ['p1' => $followUp->id])
            : __('Komplain tercatat dan ditambahkan ke request #:p1 yang sedang berjalan.', ['p1' => $followUp->id]));
    }

    protected function find(Request $request, int $id): MaintenanceRequest
    {
        return MaintenanceRequest::query()
            ->where('company_id', $request->user()->company_id)
            ->where('requested_by', $request->user()->id)
            ->findOrFail($id);
    }
}
