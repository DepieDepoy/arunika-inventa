<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Complaint;
use App\Models\ComplaintPoint;
use App\Models\Location;
use App\Services\Complaint\ComplaintService;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * QR Keluhan di dashboard: daftar laporan (sesuai cakupan cabang / PT user) dan
 * pengelolaan titik QR beserta poster cetaknya.
 */
class ComplaintController extends Controller
{
    public function __construct(protected ComplaintService $service)
    {
    }

    /*
    |--------------------------------------------------------------------------
    | LAPORAN
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): View
    {
        $user = Auth::user();
        $companyId = (int) $user->company_id;
        $status = array_key_exists((string) $request->query('status'), Complaint::STATUSES) ? (string) $request->query('status') : '';
        $kind = array_key_exists((string) $request->query('kind'), Complaint::KINDS) ? (string) $request->query('kind') : '';
        $branchId = BranchAccess::find($companyId, $request->query('branch_id'), $user)?->id;
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 60);

        $base = BranchAccess::scopeBranches(Complaint::query()->where('company_id', $companyId), $user);

        $complaints = (clone $base)
            ->when($status !== '', fn ($w) => $w->where('status', $status))
            ->when($kind !== '', fn ($w) => $w->where('kind', $kind))
            ->when($branchId, fn ($w) => $w->where('branch_id', $branchId))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('ticket_no', 'like', '%' . $q . '%')->orWhere('description', 'like', '%' . $q . '%')))
            ->with(['branch:id,branch_name,parent_id,is_entity,is_head_office,legal_name,company_id', 'point:id,name,location_id', 'point.location:id,name', 'handler:id,name'])
            ->orderByRaw("FIELD(status, 'new', 'in_progress') DESC")
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $branches = BranchAccess::options($companyId, $user, false);

        return view('dashboard.complaint.index', [
            'complaints' => $complaints,
            'counts' => (clone $base)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'status' => $status,
            'kind' => $kind,
            'branchId' => $branchId,
            'q' => $q,
            'branches' => $branches->count() > 1 ? BranchAccess::treeIfMulti($branches) : collect(),
            'canManage' => $user->hasPermission('complaint.manage'),
        ]);
    }

    public function update(Request $request, int $complaint): RedirectResponse
    {
        $model = $this->findComplaint($complaint);
        $data = $request->validate([
            'status' => ['required', 'string'],
            'resolution_note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->service->updateStatus($model, Auth::user(), $data['status'], $data['resolution_note'] ?? null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return back()->with('success', __('Laporan :p1 diperbarui: :p2.', ['p1' => $model->ticket_no, 'p2' => $model->statusLabel()]));
    }

    /*
    |--------------------------------------------------------------------------
    | TITIK QR
    |--------------------------------------------------------------------------
    */

    public function points(): View
    {
        $user = Auth::user();
        $companyId = (int) $user->company_id;

        $points = BranchAccess::scopeBranches(ComplaintPoint::query()->where('company_id', $companyId), $user)
            ->with(['branch', 'location:id,name'])
            ->withCount(['complaints', 'complaints as open_count' => fn ($q) => $q->whereIn('status', ['new', 'in_progress'])])
            ->orderBy('branch_id')
            ->orderBy('name')
            ->get();

        $branches = BranchAccess::options($companyId, $user);

        return view('dashboard.complaint.points', [
            'points' => $points,
            'branches' => $branches,
            'locations' => BranchAccess::scopeBranches(Location::query()->where('company_id', $companyId)->where('status', 1), $user)
                ->orderBy('name')->get(['id', 'name', 'branch_id']),
        ]);
    }

    public function storePoint(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $companyId = (int) $user->company_id;
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:150'],
        ], ['name.required' => __('Nama titik QR wajib diisi.')]);

        $branch = BranchAccess::find($companyId, $data['branch_id'], $user);
        if (!$branch) {
            return back()->withErrors(['branch_id' => __('Cabang tidak valid.')])->withInput();
        }

        $locationId = null;
        if (!empty($data['location_id'])) {
            $locationId = Location::query()->where('company_id', $companyId)->where('branch_id', $branch->id)->whereKey($data['location_id'])->value('id');
            if (!$locationId) {
                return back()->withErrors(['location_id' => __('Lokasi tidak ada di cabang ini.')])->withInput();
            }
        }

        $point = ComplaintPoint::create([
            'company_id' => $companyId,
            'branch_id' => $branch->id,
            'location_id' => $locationId,
            'name' => trim($data['name']),
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        return redirect()->route('complaints.points.index')
            ->with('success', __('Titik QR ":p1" dibuat. Cetak posternya lalu tempel di lokasi.', ['p1' => $point->name]))
            ->with('created_point', $point->id);
    }

    public function togglePoint(int $point): RedirectResponse
    {
        $model = $this->findPoint($point);
        $model->update(['is_active' => !$model->is_active]);

        return back()->with('success', $model->is_active
            ? __('Titik QR ":p1" diaktifkan.', ['p1' => $model->name])
            : __('Titik QR ":p1" dinonaktifkan. Scan QR akan menampilkan pesan tidak aktif.', ['p1' => $model->name]));
    }

    /** Poster A5/A4 berisi QR untuk dicetak & ditempel. */
    public function printPoint(int $point): View
    {
        $model = $this->findPoint($point)->load('branch', 'location');
        $company = \App\Models\Company::query()->find($model->company_id);

        return view('dashboard.complaint.print', [
            'point' => $model,
            'entityName' => $model->branch?->entityName(),
            'logoUrl' => \App\Services\CompanyBranding::logoUrl($company),
        ]);
    }

    protected function findComplaint(int $id): Complaint
    {
        return BranchAccess::scopeBranches(Complaint::query()->where('company_id', Auth::user()->company_id), Auth::user())->findOrFail($id);
    }

    protected function findPoint(int $id): ComplaintPoint
    {
        return BranchAccess::scopeBranches(ComplaintPoint::query()->where('company_id', Auth::user()->company_id), Auth::user())->findOrFail($id);
    }
}
