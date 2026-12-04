<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Dashboard\HandoverController as WebHandoverController;
use App\Models\HandoverDocument;
use App\Services\Asset\HandoverService;
use App\Support\BranchAccess;
use App\Support\NotificationCloser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * BAST (berita acara serah terima) untuk aplikasi mobile — fitur Enterprise handover_document.
 *
 * GET  /handovers?tab=mine|all&search=   daftar (tab all = pengelola aset, izin asset.edit)
 * GET  /handovers/{id}                    detail + print_url (tautan cetak/PDF 30 menit)
 * POST /handovers/{id}/confirm            Pihak II menyatakan sudah menerima (note?)
 */
class HandoverController extends ApiController
{
    public function __construct(protected HandoverService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $canAll = $user->hasPermission('asset.edit');
        $tab = $canAll && $request->query('tab') === 'all' ? 'all' : 'mine';
        $q = mb_substr(trim((string) $request->query('search', '')), 0, 60);

        $documents = ($tab === 'all' ? $this->managed($request) : $this->mine($request))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('document_no', 'like', '%' . $q . '%')
                ->orWhere('first_party_name', 'like', '%' . $q . '%')
                ->orWhere('second_party_name', 'like', '%' . $q . '%')
                ->orWhere('items', 'like', '%' . $q . '%')))
            ->when($request->query('status') === 'pending', fn ($w) => $w->where('status', 'pending'))
            ->orderByRaw("(status = 'pending' AND second_party_id = ?) DESC", [$user->id])
            ->latest('id')
            ->paginate($this->perPage($request));

        $response = $this->paginated('handovers', $documents, fn (HandoverDocument $d) => self::summary($d, $user->id));

        $payload = $response->getData(true);
        $payload['data']['tab'] = $tab;
        $payload['data']['can_view_all'] = $canAll;
        $payload['data']['pending_count'] = $this->service->pendingCountFor($user);

        return response()->json($payload);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $doc = $this->find($request, $id);

        if (!$doc) {
            return $this->fail(__('Berita acara tidak ditemukan.'), 'NOT_FOUND', 404);
        }

        NotificationCloser::markRead($user, 'handover', 'handover_id', (int) $doc->id);

        return $this->ok(['handover' => $this->detail($doc->load('confirmer:id,name'), $user->id)]);
    }

    public function confirm(Request $request, int $id): JsonResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        $user = $request->user();
        $doc = $this->mine($request)->find($id);

        if (!$doc) {
            return $this->fail(__('Berita acara tidak ditemukan.'), 'NOT_FOUND', 404);
        }
        if ((int) $doc->second_party_id !== (int) $user->id) {
            return $this->fail(__('Hanya penerima yang dapat mengonfirmasi berita acara ini.'), 'FORBIDDEN', 403);
        }

        try {
            $doc = $this->service->confirm($doc, $user, $note);
        } catch (ValidationException) {
            return $this->fail(__('Berita acara ini sudah dikonfirmasi.'), 'ALREADY_CONFIRMED', 422);
        }

        return $this->ok(
            ['handover' => $this->detail($doc->fresh()->load('confirmer:id,name'), $user->id)],
            __('Penerimaan :p1 dikonfirmasi. Terima kasih.', ['p1' => $doc->document_no])
        );
    }

    /** Ringkasan untuk daftar & untuk detail mutasi (transfer.handover). */
    public static function summary(HandoverDocument $d, ?int $userId = null): array
    {
        $items = (array) $d->items;

        return [
            'id' => $d->id,
            'document_no' => $d->document_no,
            'type' => $d->type,
            'type_label' => $d->typeLabel(),
            'status' => $d->status,
            'status_label' => $d->isPending() ? __('Menunggu konfirmasi') : __('Dikonfirmasi'),
            'entity_name' => $d->entity_name,
            'branch_name' => $d->branch_name,
            'first_party' => ['id' => $d->first_party_id, 'name' => $d->first_party_name, 'title' => $d->first_party_title],
            'second_party' => ['id' => $d->second_party_id, 'name' => $d->second_party_name, 'title' => $d->second_party_title],
            'items_count' => count($items),
            'first_item' => $items[0]['name'] ?? null,
            'handed_at' => $d->handed_at?->toIso8601String(),
            'confirmed_at' => $d->confirmed_at?->toIso8601String(),
            'branch_transfer_id' => $d->branch_transfer_id,
            'can_confirm' => $userId !== null && $d->isPending() && (int) $d->second_party_id === $userId,
            // Halaman cetak (A4) di browser HP, simpan sebagai PDF. Berlaku 30 menit.
            'print_url' => WebHandoverController::signedPrintUrl($d),
        ];
    }

    protected function detail(HandoverDocument $d, int $userId): array
    {
        return self::summary($d, $userId) + [
            'notes' => $d->notes,
            'confirm_note' => $d->confirm_note,
            'confirmed_by' => $d->confirmer?->name,
            'items' => collect((array) $d->items)->map(fn ($i) => [
                'asset_id' => $i['asset_id'] ?? null,
                'code' => $i['code'] ?? null,
                'name' => $i['name'] ?? null,
                'category' => $i['category'] ?? null,
                'brand' => $i['brand'] ?? null,
                'serial_number' => $i['serial_number'] ?? null,
                'condition' => $i['condition'] ?? null,
                'location' => $i['location'] ?? null,
            ])->values(),
        ];
    }

    protected function find(Request $request, int $id): ?HandoverDocument
    {
        return $this->mine($request)->find($id)
            ?? ($request->user()->hasPermission('asset.edit') ? $this->managed($request)->find($id) : null);
    }

    protected function mine(Request $request): Builder
    {
        $user = $request->user();

        return HandoverDocument::query()
            ->where('company_id', $user->company_id)
            ->where(fn ($q) => $q->where('first_party_id', $user->id)->orWhere('second_party_id', $user->id));
    }

    protected function managed(Request $request): Builder
    {
        $user = $request->user();

        return BranchAccess::scopeBranches(HandoverDocument::query()->where('company_id', $user->company_id), $user);
    }
}
