<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ApprovalStep;
use App\Models\AssetRequest;
use App\Models\Category;
use App\Models\Company;
use App\Services\Approval\ApprovalChain;
use App\Services\Asset\AssetRequestService;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Permintaan Aset: ajukan → disetujui → dicatat sebagai aset.
 *
 * Siapa melihat apa:
 *  - pengaju: permintaannya sendiri
 *  - penyetuju (asset.request_approve) & pencatat (asset.create): semua permintaan di cabang yang bisa diaksesnya
 */
class AssetRequestController extends Controller
{
    public function __construct(protected AssetRequestService $service, protected ApprovalChain $chain)
    {
    }

    public function index(Request $request): View
    {
        $user = Auth::user();
        $seesAll = $user->hasPermission('asset.request_approve') || $user->hasPermission('asset.create');
        // Penyetuju / pencatat: tampilan awal hanya yang menunggu persetujuan (data bertahun-tahun
        // tidak langsung tampil semua). Pengaju: semua permintaannya sendiri.
        $status = (string) $request->query('status', $seesAll ? AssetRequest::STATUS_PENDING : 'all');
        $status = array_key_exists($status, AssetRequest::STATUSES) ? $status : '';
        $branches = BranchAccess::accessibleBranchIds($user);

        // Periode: yang masih terbuka selalu tampil; yang sudah selesai disaring tanggal pengajuan.
        [$period, $from, $to] = AssetRequest::periodRange($request->query('period'), $request->query('from'), $request->query('to'));

        $base = AssetRequest::query()->where('company_id', $user->company_id)
            ->when(!$seesAll, fn ($q) => $q->where('requested_by', $user->id))
            ->when($seesAll && $branches !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('branch_id', $branches)->orWhere('requested_by', $user->id)))
            ->inPeriod($from, $to);

        $requests = (clone $base)
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->with(['requester:id,name,job_title', 'decider:id,name', 'category:id,category_name', 'branch:id,branch_name', 'forUser:id,name'])
            ->orderByRaw("FIELD(status, 'pending', 'approved') DESC")
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $steps = ApprovalStep::query()
            ->where('approvable_type', (new AssetRequest())->getMorphClass())
            ->whereIn('approvable_id', $requests->pluck('id'))
            ->with('approver:id,name')
            ->orderBy('step_no')
            ->get()
            ->groupBy('approvable_id');

        return view('dashboard.asset-request.index', [
            'requests' => $requests,
            'steps' => $steps,
            'status' => $status,
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'counts' => (clone $base)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'company' => Company::query()->find($user->company_id),
            'canRecord' => $user->hasPermission('asset.create'),
        ]);
    }

    public function create(): View
    {
        $user = Auth::user();

        return view('dashboard.asset-request.create', [
            'categories' => Category::query()->where('company_id', $user->company_id)->where('status', 1)->orderBy('category_name')->get(['id', 'category_name']),
            'branches' => BranchAccess::options((int) $user->company_id, $user),
            'defaultBranch' => BranchAccess::defaultBranchId((int) $user->company_id, $user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) Auth::user()->company_id;
        $data = $request->validate([
            'item_name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('company_id', $companyId)],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'estimated_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'branch_id' => ['nullable', 'integer'],
            'location' => ['nullable', 'string', 'max:255'],
            'for_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $companyId)],
            'needed_by' => ['required', 'date', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'item_name.required' => __('Nama barang wajib diisi.'),
            'needed_by.required' => __('Tanggal dibutuhkan wajib diisi.'),
            'needed_by.after_or_equal' => __('Tanggal dibutuhkan tidak boleh sebelum hari ini.'),
            'reason.required' => __('Alasan / kebutuhan wajib diisi.'),
            'reason.min' => __('Alasan / kebutuhan minimal 10 karakter.'),
        ]);

        try {
            $assetRequest = $this->service->create(Auth::user(), $data, $request->file('document'));
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('asset-requests.index')
            ->with('success', __('Permintaan :p1 terkirim dan menunggu persetujuan.', ['p1' => $assetRequest->request_no]));
    }

    public function approve(Request $request, int $assetRequest): RedirectResponse
    {
        $model = $this->find($assetRequest);
        $note = $request->validate(['decision_note' => ['nullable', 'string', 'max:500']])['decision_note'] ?? null;

        try {
            $result = $this->service->approve($model, Auth::user(), $note);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        if ($result->isPending()) {
            return back()->with('success', __('Permintaan :p1 disetujui dan diteruskan ke :p2.', ['p1' => $result->request_no, 'p2' => $this->chain->current($result)?->approver?->name ?? '-']));
        }

        return back()->with('success', __('Permintaan :p1 disetujui. Petugas aset bisa mencatatnya setelah barang diterima.', ['p1' => $result->request_no]));
    }

    public function reject(Request $request, int $assetRequest): RedirectResponse
    {
        $model = $this->find($assetRequest);
        $note = (string) $request->validate(['decision_note' => ['required', 'string', 'min:5', 'max:500']], [
            'decision_note.required' => __('Alasan penolakan wajib diisi.'),
            'decision_note.min' => __('Alasan penolakan minimal 5 karakter.'),
        ])['decision_note'];

        try {
            $this->service->reject($model, Auth::user(), $note);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', __('Permintaan :p1 ditolak.', ['p1' => $model->request_no]));
    }

    public function withdraw(int $assetRequest): RedirectResponse
    {
        $model = $this->find($assetRequest);

        try {
            $this->service->withdraw($model, Auth::user());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', __('Permintaan :p1 ditarik.', ['p1' => $model->request_no]));
    }

    public function close(Request $request, int $assetRequest): RedirectResponse
    {
        abort_unless(Auth::user()->hasPermission('asset.create'), 403);
        $model = $this->find($assetRequest);
        $note = (string) $request->validate(['close_note' => ['required', 'string', 'min:5', 'max:300']], [
            'close_note.required' => __('Alasan penutupan wajib diisi.'),
        ])['close_note'];

        try {
            $this->service->close($model, Auth::user(), $note);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', __('Permintaan :p1 ditutup.', ['p1' => $model->request_no]));
    }

    /** Pengaju, penyetuju tahap (berjenjang), atau pemilik hak di cabangnya. */
    protected function find(int $id): AssetRequest
    {
        $user = Auth::user();
        $model = AssetRequest::query()->where('company_id', $user->company_id)->findOrFail($id);

        $assigned = ApprovalStep::query()
            ->where('approvable_type', $model->getMorphClass())
            ->where('approvable_id', $model->id)
            ->where('approver_id', $user->id)
            ->exists();

        $branches = BranchAccess::accessibleBranchIds($user);
        $inBranch = $branches === null || in_array((int) $model->branch_id, $branches, true);

        abort_unless($assigned || (int) $model->requested_by === (int) $user->id || $inBranch, 404);

        return $model;
    }
}
