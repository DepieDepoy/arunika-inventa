<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\HandoverDocument;
use App\Services\Asset\HandoverService;
use App\Support\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * BAST: daftar berita acara, konfirmasi penerima, dan halaman cetak.
 *
 *  - Setiap user melihat BAST di mana ia Pihak I / Pihak II (tab "Saya").
 *  - Pengelola aset (asset.edit) melihat semua BAST di cakupan cabang / PT-nya.
 */
class HandoverController extends Controller
{
    public function __construct(protected HandoverService $service)
    {
    }

    public function index(Request $request): View
    {
        $user = Auth::user();
        $canAll = $user->hasPermission('asset.edit');
        $tab = $canAll && $request->query('tab') === 'all' ? 'all' : 'mine';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 60);

        $documents = ($tab === 'all' ? $this->managed() : $this->mine())
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('document_no', 'like', '%' . $q . '%')
                ->orWhere('first_party_name', 'like', '%' . $q . '%')
                ->orWhere('second_party_name', 'like', '%' . $q . '%')
                ->orWhere('items', 'like', '%' . $q . '%')))
            ->orderByRaw("(status = 'pending' AND second_party_id = ?) DESC", [$user->id])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('dashboard.handover.index', [
            'documents' => $documents,
            'tab' => $tab,
            'q' => $q,
            'canAll' => $canAll,
            'pendingMine' => $this->service->pendingCountFor($user),
        ]);
    }

    public function confirm(Request $request, int $document): RedirectResponse
    {
        $note = $request->validate(['confirm_note' => ['nullable', 'string', 'max:500']])['confirm_note'] ?? null;

        try {
            $model = $this->service->confirm($this->mine()->findOrFail($document), Auth::user(), $note);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', __('Penerimaan :p1 dikonfirmasi. Terima kasih.', ['p1' => $model->document_no]));
    }

    public function print(int $document): View
    {
        $user = Auth::user();
        $model = $this->mine()->find($document)
            ?? ($user->hasPermission('asset.edit') ? $this->managed()->find($document) : null);

        abort_unless($model, 404);

        \App\Support\NotificationCloser::markRead($user, 'handover', 'handover_id', (int) $model->id);

        return $this->render($model);
    }

    /**
     * Cetak dari aplikasi mobile: tautan bertanda tangan & berbatas waktu (print_url di API),
     * dibuka di browser HP tanpa login web.
     */
    public function signedPrint(int $document): View
    {
        return $this->render(HandoverDocument::query()->findOrFail($document));
    }

    public static function signedPrintUrl(HandoverDocument $document): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('handovers.signed-print', now()->addMinutes(30), ['document' => $document->id]);
    }

    protected function render(HandoverDocument $model): View
    {
        $company = \App\Models\Company::query()->find($model->company_id);

        return view('dashboard.handover.print', [
            'doc' => $model->load('confirmer:id,name'),
            'logoUrl' => \App\Services\CompanyBranding::logoUrl($company),
            'company' => $company,
        ]);
    }

    protected function mine(): Builder
    {
        $user = Auth::user();

        return HandoverDocument::query()
            ->where('company_id', $user->company_id)
            ->where(fn ($q) => $q->where('first_party_id', $user->id)->orWhere('second_party_id', $user->id));
    }

    protected function managed(): Builder
    {
        $user = Auth::user();

        return BranchAccess::scopeBranches(HandoverDocument::query()->where('company_id', $user->company_id), $user);
    }
}
