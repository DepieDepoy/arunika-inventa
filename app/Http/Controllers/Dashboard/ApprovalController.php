<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ApprovalStep;
use App\Models\Asset;
use App\Models\AssetDisposalRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * "Persetujuan Saya": semua tahap approval berjenjang yang ditujukan ke user ini.
 * Terbuka untuk semua user login; yang tampil hanya tahap miliknya sendiri.
 */
class ApprovalController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $tab = $request->query('tab') === 'history' ? 'history' : 'pending';

        $base = ApprovalStep::query()
            ->where('company_id', $user->company_id)
            ->where('approver_id', $user->id);

        $steps = (clone $base)
            ->when($tab === 'pending',
                fn ($q) => $q->where('status', ApprovalStep::PENDING)->orderBy('created_at'),
                fn ($q) => $q->whereIn('status', [ApprovalStep::APPROVED, ApprovalStep::REJECTED])->latest('decided_at'))
            ->paginate(20)
            ->withQueryString();

        // Detail pengajuan (saat ini: penghapusan aset). Tanpa filter cabang karena
        // penyetuju ditunjuk langsung oleh rantai atasan.
        $disposalType = (new AssetDisposalRequest())->getMorphClass();
        $requestIds = $steps->where('approvable_type', $disposalType)->pluck('approvable_id');

        $requests = AssetDisposalRequest::query()->withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->whereIn('id', $requestIds)
            ->with(['requester:id,name,job_title'])
            ->get()
            ->keyBy('id');

        $assets = Asset::query()->withoutGlobalScopes()->withTrashed()
            ->whereIn('id', $requests->pluck('asset_id'))
            ->get(['id', 'asset_code', 'asset_name', 'location', 'purchase_price'])
            ->keyBy('id');

        $allSteps = ApprovalStep::query()
            ->where('approvable_type', $disposalType)
            ->whereIn('approvable_id', $requestIds)
            ->with('approver:id,name')
            ->orderBy('step_no')
            ->get()
            ->groupBy('approvable_id');

        // Permintaan aset.
        $assetRequestType = (new \App\Models\AssetRequest())->getMorphClass();
        $assetRequestIds = $steps->where('approvable_type', $assetRequestType)->pluck('approvable_id');
        $assetRequests = \App\Models\AssetRequest::query()
            ->where('company_id', $user->company_id)
            ->whereIn('id', $assetRequestIds)
            ->with(['requester:id,name,job_title', 'category:id,category_name', 'branch:id,branch_name'])
            ->get()
            ->keyBy('id');
        $assetRequestSteps = ApprovalStep::query()
            ->where('approvable_type', $assetRequestType)
            ->whereIn('approvable_id', $assetRequestIds)
            ->with('approver:id,name')
            ->orderBy('step_no')
            ->get()
            ->groupBy('approvable_id');

        return view('dashboard.approval.index', [
            'assetRequestType' => $assetRequestType,
            'assetRequests' => $assetRequests,
            'assetRequestSteps' => $assetRequestSteps,
            'tab' => $tab,
            'steps' => $steps,
            'requests' => $requests,
            'assets' => $assets,
            'allSteps' => $allSteps,
            'disposalType' => $disposalType,
            'pendingCount' => (clone $base)->where('status', ApprovalStep::PENDING)->count(),
        ]);
    }
}
