<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceChecklist;
use App\Models\MaintenanceRequest;
use App\Services\Maintenance\MaintenanceConfirmationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Halaman pelapor untuk mengonfirmasi hasil perbaikan (serah terima digital).
 * Hanya request milik user login yang tampil.
 */
class MaintenanceConfirmationController extends Controller
{
    public function __construct(
        protected MaintenanceConfirmationService $confirmations
    ) {
    }

    public function index(): View
    {
        $user = Auth::user();

        $base = fn () => MaintenanceRequest::query()
            ->where('company_id', $user->company_id)
            ->where('requested_by', $user->id)
            ->where('status', 'completed')
            ->with(['asset:id,asset_name,asset_code', 'handler:id,name', 'confirmer:id,name', 'maintenance.photos', 'followUps:id,follow_up_of_id,status']);

        $pending = $base()->where('confirmation_status', 'pending')->orderBy('confirmation_due_at')->get();
        $history = $base()->whereIn('confirmation_status', ['confirmed', 'auto_confirmed', 'rejected'])->latest('confirmed_at')->limit(20)->get();

        $checklists = MaintenanceChecklist::query()
            ->whereIn('maintenance_request_id', $pending->pluck('id')->merge($history->pluck('id')))
            ->with('answers', 'filler:id,name')
            ->get()
            ->keyBy('maintenance_request_id');

        return view('dashboard.maintenance.confirmations.index', [
            'pending' => $pending,
            'history' => $history,
            'checklists' => $checklists,
            'enabled' => $this->confirmations->enabledFor((int) $user->company_id),
        ]);
    }

    public function confirm(MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $this->confirmations->confirm($maintenanceRequest, Auth::user());

        return redirect()->route('maintenance.confirmations.index')
            ->with('success', __('Terima kasih, hasil pekerjaan telah dikonfirmasi.'));
    }

    public function reject(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'note.required' => __('Jelaskan apa yang belum beres (minimal 5 karakter).'),
            'note.min' => __('Jelaskan apa yang belum beres (minimal 5 karakter).'),
        ]);

        $followUp = $this->confirmations->reject($maintenanceRequest, Auth::user(), $data['note']);

        return redirect()->route('maintenance.confirmations.index')
            ->with('success', (int) $followUp->follow_up_of_id === (int) $maintenanceRequest->id
                ? __('Komplain tercatat. Request lanjutan #:p1 dibuat dan tim maintenance sudah diberi tahu.', ['p1' => $followUp->id])
                : __('Komplain tercatat dan ditambahkan ke request #:p1 yang sedang berjalan.', ['p1' => $followUp->id]));
    }
}
