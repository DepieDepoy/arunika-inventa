@extends('dashboard.layouts.wrapper')

@section('title', __('Permintaan Aset'))

@section('content')
@php
    $rp = fn ($v) => 'Rp' . number_format((float) $v, 0, ',', '.');
    $chip = [
        'pending' => 'background:#fef3c7;color:#92400e', 'approved' => 'background:#dbeafe;color:#1e40af',
        'fulfilled' => 'background:#dcfce7;color:#166534', 'rejected' => 'background:#fee2e2;color:#991b1b', 'withdrawn' => 'background:#eef2f7;color:#4b5a6e',
    ];
    $me = auth()->user();
    $canApproveRegular = $me->hasPermission('asset.request_approve');
@endphp
<style>
    .ar-card { background:var(--bs-body-bg); border:1px solid rgba(15,27,45,.08); border-radius:16px; box-shadow:0 1px 2px rgba(15,27,45,.04), 0 8px 24px -16px rgba(15,27,45,.16); }
    .ar-tabs { display:flex; flex-wrap:wrap; gap:6px; }
    .ar-tabs a { font-size:.8rem; font-weight:700; padding:6px 12px; border-radius:999px; background:var(--bs-tertiary-bg, #f4f7fb); color:inherit; text-decoration:none; border:1px solid transparent; }
    .ar-tabs a.on { border-color:#1f5fbf; color:#1f5fbf; background:#e8f0fd; }
    .ar-chip { font-size:.72rem; font-weight:800; padding:3px 10px; border-radius:999px; white-space:nowrap; }
    .ar-item { border-top:1px solid rgba(15,27,45,.08); padding:16px 18px; }
    .ar-item:first-child { border-top:0; }
    .ar-grid { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:10px; margin-top:10px; }
    .ar-grid > div { background:var(--bs-tertiary-bg, #f4f7fb); border-radius:10px; padding:8px 12px; min-width:0; }
    .ar-grid small { display:block; font-size:.68rem; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:#8592a6; }
    @media (max-width: 767.98px) { .ar-grid { grid-template-columns:repeat(2, minmax(0,1fr)); } }
    .ar-steps { display:flex; flex-wrap:wrap; gap:6px; margin-top:10px; align-items:center; }
    .ar-step { font-size:.74rem; padding:5px 10px; border-radius:10px; background:var(--bs-tertiary-bg, #f4f7fb); border:1px solid rgba(15,27,45,.08); }
    .ar-step.approved { background:#dcfce7; color:#166534; }
    .ar-step.pending { background:#fef3c7; color:#92400e; }
    .ar-step.rejected { background:#fee2e2; color:#991b1b; }
    .ar-step.cancelled { opacity:.55; text-decoration:line-through; }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="ar-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
            <div>
                <h4 class="mb-1 fw-bold"><i class="bi bi-cart-plus me-1 text-primary"></i>{{ __('Permintaan Aset') }}</h4>
                <div class="text-muted small">
                    @if($company?->requiresAssetApproval())
                        {{ __('Aset baru diajukan dulu dan dicatat setelah disetujui.') }}
                    @else
                        {{ __('Approval aset sedang tidak aktif; aset bisa ditambahkan langsung. Permintaan tetap bisa dipakai untuk pengadaan.') }}
                    @endif
                </div>
            </div>
            @if($me->hasPermission('asset.request'))
                <a href="{{ route('asset-requests.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('Ajukan Permintaan') }}</a>
            @endif
        </div>
        @php
            $periodQuery = array_filter(['period' => $period, 'from' => $period === 'custom' ? $from->toDateString() : null, 'to' => $period === 'custom' ? $to->toDateString() : null]);
        @endphp
        <div class="d-flex flex-wrap justify-content-between gap-2 align-items-center mt-3">
            <div class="ar-tabs">
                <a href="{{ route('asset-requests.index', ['status' => 'all'] + $periodQuery) }}" class="{{ $status === '' ? 'on' : '' }}">{{ __('Semua') }} · {{ (int) $counts->sum() }}</a>
                @foreach(\App\Models\AssetRequest::STATUSES as $k => $label)
                    <a href="{{ route('asset-requests.index', ['status' => $k] + $periodQuery) }}" class="{{ $status === $k ? 'on' : '' }}">{{ __($label) }} · {{ (int) ($counts[$k] ?? 0) }}</a>
                @endforeach
            </div>
            <form method="GET" class="d-flex flex-wrap gap-2 align-items-center" id="arPeriod">
                <input type="hidden" name="status" value="{{ $status === '' ? 'all' : $status }}">
                <select name="period" class="form-select form-select-sm" style="width:auto" onchange="document.getElementById('arCustom').classList.toggle('d-none', this.value !== 'custom'); if (this.value !== 'custom') this.form.submit();">
                    @foreach(\App\Models\AssetRequest::PERIODS as $k => $label)
                        <option value="{{ $k }}" @selected($period === $k)>{{ __($label) }}</option>
                    @endforeach
                </select>
                <span id="arCustom" class="d-flex gap-1 align-items-center {{ $period === 'custom' ? '' : 'd-none' }}">
                    <input type="date" name="from" class="form-control form-control-sm" value="{{ $from->toDateString() }}" max="{{ today()->toDateString() }}">
                    <span class="text-muted small">–</span>
                    <input type="date" name="to" class="form-control form-control-sm" value="{{ $to->toDateString() }}" max="{{ today()->toDateString() }}">
                    <button class="btn btn-sm btn-primary">{{ __('Tampilkan') }}</button>
                </span>
            </form>
        </div>
        <div class="small text-muted mt-2">
            <i class="bi bi-info-circle"></i>
            {{ __('Menampilkan pengajuan :p1 – :p2. Permintaan yang masih menunggu persetujuan atau belum dicatat selalu tampil, berapa pun umurnya.', ['p1' => $from->translatedFormat('d M Y'), 'p2' => $to->translatedFormat('d M Y')]) }}
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-1"></i> {{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="ar-card">
        @forelse($requests as $r)
            @php
                $mine = (int) $r->requested_by === (int) $me->id;
                $rSteps = $steps[$r->id] ?? collect();
                $cur = $rSteps->firstWhere('status', 'pending');
                $mayDecide = $r->isPending() && !$mine && ($rSteps->isNotEmpty() ? $cur && (int) $cur->approver_id === (int) $me->id : $canApproveRegular);
            @endphp
            <div class="ar-item">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <div>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <b>{{ $r->request_no }}</b>
                            <span class="ar-chip" style="{{ $chip[$r->status] ?? '' }}">{{ __($r->statusLabel()) }}</span>
                            @if($r->status === 'approved' && $r->fulfilled_quantity > 0)<span class="small text-muted">{{ __(':p1 dari :p2 sudah dicatat', ['p1' => $r->fulfilled_quantity, 'p2' => $r->quantity]) }}</span>@endif
                        </div>
                        <div class="fw-semibold mt-1">{{ $r->quantity }} × {{ $r->item_name }}</div>
                        <div class="text-muted small mt-1">
                            {{ __('Diajukan :p1 oleh :p2', ['p1' => $r->created_at?->translatedFormat('d M Y H:i'), 'p2' => $r->requester?->name ?? '—']) }}
                            @if($r->decided_at && !$r->isPending()) · {{ __(':p1 :p2 oleh :p3', ['p1' => __($r->statusLabel()), 'p2' => $r->decided_at->translatedFormat('d M Y'), 'p3' => $r->decider?->name ?? '—']) }}@endif
                        </div>
                    </div>
                    @if($r->document_path)
                        <a href="{{ asset('storage/' . $r->document_path) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-paperclip me-1"></i>{{ __('Lampiran') }}</a>
                    @endif
                </div>

                <div class="ar-grid">
                    <div><small>{{ __('Kategori') }}</small><b>{{ $r->category?->category_name ?? '—' }}</b></div>
                    <div><small>{{ __('Perkiraan total') }}</small><b>{{ $rp($r->totalEstimate()) }}</b></div>
                    <div><small>{{ __('Cabang / lokasi') }}</small><b>{{ $r->branch?->branch_name ?? '—' }}{{ $r->location ? ' · ' . $r->location : '' }}</b></div>
                    <div><small>{{ __('Dibutuhkan') }}</small><b>{{ $r->needed_by?->translatedFormat('d M Y') ?? '—' }}</b></div>
                </div>

                @if($rSteps->isNotEmpty())
                    <div class="ar-steps">
                        @foreach($rSteps as $st)
                            <span class="ar-step {{ $st->status }}" title="{{ $st->note }}"><b>{{ __('Tahap :p1', ['p1' => $st->step_no]) }}</b> · {{ $st->approver?->name ?? '—' }}@if($st->approver_level) ({{ $st->approver_level }})@endif</span>
                            @if(!$loop->last)<i class="bi bi-chevron-right text-muted small"></i>@endif
                        @endforeach
                    </div>
                @endif

                <div class="small mt-2"><span class="text-muted">{{ __('Alasan:') }}</span> {{ $r->reason }}</div>
                @if($r->decision_note)<div class="small mt-1"><span class="text-muted">{{ __('Catatan keputusan:') }}</span> {{ $r->decision_note }}</div>@endif

                <div class="d-flex flex-wrap gap-2 mt-3">
                    @if($mayDecide)
                        <form method="POST" action="{{ route('asset-requests.approve', $r->id) }}" class="d-flex gap-2 flex-wrap">
                            @csrf
                            <input type="text" name="decision_note" class="form-control form-control-sm" style="width:200px" maxlength="500" placeholder="{{ __('Catatan (opsional)') }}">
                            <button class="btn btn-sm btn-success"><i class="bi bi-check2 me-1"></i>{{ __('Setujui') }}</button>
                        </form>
                        <form method="POST" action="{{ route('asset-requests.reject', $r->id) }}" class="d-flex gap-2 flex-wrap">
                            @csrf
                            <input type="text" name="decision_note" class="form-control form-control-sm" style="width:200px" maxlength="500" minlength="5" required placeholder="{{ __('Alasan penolakan') }}">
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg me-1"></i>{{ __('Tolak') }}</button>
                        </form>
                    @elseif($r->isPending() && $mine)
                        <span class="small text-muted align-self-center"><i class="bi bi-hourglass-split me-1"></i>{{ $cur ? __('Menunggu keputusan :p1.', ['p1' => $cur->approver?->name ?? '—']) : __('Menunggu keputusan penyetuju.') }}</span>
                        <form method="POST" action="{{ route('asset-requests.withdraw', $r->id) }}" class="m-0" onsubmit="return confirm(@js(__('Tarik permintaan ini?')))">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Tarik') }}</button>
                        </form>
                    @elseif($r->isPending())
                        <span class="small text-muted"><i class="bi bi-hourglass-split me-1"></i>{{ $cur ? __('Menunggu keputusan :p1.', ['p1' => $cur->approver?->name ?? '—']) : __('Menunggu keputusan penyetuju.') }}</span>
                    @endif

                    @if($r->isOpenForFulfillment() && $canRecord)
                        <a href="{{ route('assets.create', ['request' => $r->id]) }}" class="btn btn-sm btn-primary"><i class="bi bi-box-seam me-1"></i>{{ __('Catat sebagai aset') }} ({{ $r->remainingQuantity() }})</a>
                        <form method="POST" action="{{ route('asset-requests.close', $r->id) }}" class="d-flex gap-2 flex-wrap">
                            @csrf
                            <input type="text" name="close_note" class="form-control form-control-sm" style="width:200px" maxlength="300" minlength="5" required placeholder="{{ __('Alasan tidak jadi dibeli') }}">
                            <button class="btn btn-sm btn-outline-secondary">{{ __('Tutup sisa') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center text-muted py-5">
                <i class="bi bi-inbox" style="font-size:2rem"></i>
                <div class="mt-2">{{ __('Belum ada permintaan aset.') }}</div>
            </div>
        @endforelse
        @if($requests->hasPages())<div class="p-3">{{ $requests->links() }}</div>@endif
    </div>
</div>
@endsection
