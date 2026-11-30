@extends('dashboard.layouts.wrapper')

@section('title', __('Pengajuan Penghapusan'))

@section('content')
@php
    $rp = fn ($v) => $v === null ? '—' : 'Rp' . number_format((float) $v, 0, ',', '.');
    $chip = ['pending' => 'background:#fef3c7;color:#92400e', 'approved' => 'background:#dcfce7;color:#166534', 'rejected' => 'background:#fee2e2;color:#991b1b', 'withdrawn' => 'background:#eef2f7;color:#4b5a6e'];
    $me = auth()->user();
@endphp
<style>
    .rq-card { background:var(--bs-body-bg); border:1px solid rgba(15,27,45,.08); border-radius:16px; box-shadow:0 1px 2px rgba(15,27,45,.04), 0 8px 24px -16px rgba(15,27,45,.16); }
    .rq-tabs { display:flex; flex-wrap:wrap; gap:6px; }
    .rq-tabs a { font-size:.8rem; font-weight:700; padding:6px 12px; border-radius:999px; background:var(--bs-tertiary-bg, #f4f7fb); color:inherit; text-decoration:none; border:1px solid transparent; }
    .rq-tabs a.on { border-color:#1f5fbf; color:#1f5fbf; background:#e8f0fd; }
    .rq-chip { font-size:.72rem; font-weight:800; padding:3px 10px; border-radius:999px; white-space:nowrap; }
    .rq-item { border-top:1px solid rgba(15,27,45,.08); padding:16px 18px; }
    .rq-item:first-child { border-top:0; }
    .rq-grid { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:10px; margin-top:10px; }
    .rq-grid > div { background:var(--bs-tertiary-bg, #f4f7fb); border-radius:10px; padding:8px 12px; min-width:0; }
    .rq-grid small { display:block; font-size:.68rem; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:#8592a6; }
    @media (max-width: 767.98px) { .rq-grid { grid-template-columns:repeat(2, minmax(0,1fr)); } }
    .rq-steps { display:flex; flex-wrap:wrap; gap:6px; margin-top:10px; align-items:center; }
    .rq-step { font-size:.74rem; padding:5px 10px; border-radius:10px; background:var(--bs-tertiary-bg, #f4f7fb); border:1px solid rgba(15,27,45,.08); }
    .rq-step b { font-weight:800; }
    .rq-step.approved { background:#dcfce7; border-color:#bbf7d0; color:#166534; }
    .rq-step.pending { background:#fef3c7; border-color:#fde68a; color:#92400e; }
    .rq-step.rejected { background:#fee2e2; border-color:#fecaca; color:#991b1b; }
    .rq-step.cancelled { opacity:.55; text-decoration:line-through; }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="rq-card p-3 p-md-4 mb-4">
        <a href="{{ route('assets.disposals.index') }}" class="text-muted small d-inline-flex align-items-center gap-1 mb-1"><i class="bi bi-arrow-left"></i> {{ __('Penghapusan Aset') }}</a>
        <h4 class="mb-1 fw-bold">{{ __('Pengajuan Penghapusan') }}</h4>
        <div class="text-muted small">
            @if($approvalOn)
                {{ __('Penghapusan aset di perusahaan ini wajib disetujui. Aset baru dihapuskan setelah pengajuan disetujui; pengaju tidak bisa menyetujui pengajuannya sendiri.') }}
            @else
                {{ __('Persetujuan penghapusan saat ini tidak aktif (aset langsung dihapuskan). Riwayat pengajuan sebelumnya tetap tampil di sini.') }}
                @if($me->isCompanyAdmin())<a href="{{ route('company.edit') }}">{{ __('Atur di Profil Perusahaan') }}</a>@endif
            @endif
        </div>

        <div class="rq-tabs mt-3">
            @foreach($statuses as $k => $label)
                <a href="{{ route('assets.disposals.requests', ['status' => $k]) }}" class="{{ $status === $k ? 'on' : '' }}">{{ __($label) }} · {{ (int) ($counts[$k] ?? 0) }}</a>
            @endforeach
            <a href="{{ route('assets.disposals.requests', ['status' => 'all']) }}" class="{{ $status === 'all' ? 'on' : '' }}">{{ __('Semua') }}</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-1"></i> {{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="rq-card">
        @forelse($requests as $r)
            @php
                $mine = (int) $r->requested_by === (int) $me->id;
                $rSteps = $steps[$r->id] ?? collect();
                $curStep = $rSteps->firstWhere('status', 'pending');
                $myTurn = $curStep && (int) $curStep->approver_id === (int) $me->id;
                $isLast = $curStep && !$rSteps->contains(fn ($s) => $s->status === 'waiting');
                $mayDecide = $rSteps->isNotEmpty() ? $myTurn : ($canApprove && !$mine);
            @endphp
            <div class="rq-item">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <div>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <b>{{ $r->request_no }}</b>
                            <span class="rq-chip" style="{{ $chip[$r->status] ?? '' }}">{{ __($r->statusLabel()) }}</span>
                            <span class="text-muted small">{{ __($r->typeLabel()) }}</span>
                        </div>
                        <div class="mt-1">
                            @if($r->asset)
                                <a href="{{ route('assets.show', encryptId($r->asset->id)) }}" class="fw-semibold">{{ $r->asset->asset_code }} · {{ $r->asset->asset_name }}</a>
                                @if($r->asset->location)<span class="text-muted small"> · {{ $r->asset->location }}</span>@endif
                            @else
                                <span class="text-muted">{{ __('Aset sudah dihapus') }}</span>
                            @endif
                        </div>
                        <div class="text-muted small mt-1">
                            {{ __('Diajukan :p1 oleh :p2', ['p1' => $r->created_at?->translatedFormat('d M Y H:i'), 'p2' => $r->requester?->name ?? '—']) }}
                            @if($r->decided_at && $r->status !== 'pending')
                                · {{ __(':p1 :p2 oleh :p3', ['p1' => __($r->statusLabel()), 'p2' => $r->decided_at->translatedFormat('d M Y H:i'), 'p3' => $r->decider?->name ?? '—']) }}
                            @endif
                        </div>
                    </div>
                    @if($r->document_path)
                        <a href="{{ asset('storage/' . $r->document_path) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-text me-1"></i>{{ __('Berita acara') }}</a>
                    @endif
                </div>

                <div class="rq-grid">
                    <div><small>{{ __('Tanggal penghapusan') }}</small><b>{{ $r->disposal_date->translatedFormat('d M Y') }}</b></div>
                    <div><small>{{ __('Harga perolehan') }}</small><b>{{ $rp($r->asset?->purchase_price) }}</b></div>
                    <div><small>{{ __('Perkiraan nilai buku') }}</small><b>{{ $rp($r->book_value) }}</b></div>
                    <div><small>{{ __('Hasil penjualan / ganti') }}</small><b>{{ $rp($r->proceeds) }}</b></div>
                </div>

                @if($rSteps->isNotEmpty())
                    <div class="rq-steps">
                        @foreach($rSteps as $st)
                            <span class="rq-step {{ $st->status }}" title="{{ $st->note }}">
                                <b>{{ __('Tahap :p1', ['p1' => $st->step_no]) }}</b> · {{ $st->approver?->name ?? '—' }}
                                @if($st->approver_level)<span class="opacity-75">({{ $st->approver_level }})</span>@endif
                                @if($st->status === 'approved') <i class="bi bi-check2"></i>@elseif($st->status === 'rejected') <i class="bi bi-x-lg"></i>@elseif($st->status === 'pending') <i class="bi bi-hourglass-split"></i>@endif
                            </span>
                            @if(!$loop->last)<i class="bi bi-chevron-right text-muted small"></i>@endif
                        @endforeach
                    </div>
                @endif

                @if($r->notes)<div class="small mt-2"><span class="text-muted">{{ __('Catatan pengaju:') }}</span> {{ $r->notes }}</div>@endif
                @if($r->decision_note)<div class="small mt-1"><span class="text-muted">{{ __('Catatan keputusan:') }}</span> {{ $r->decision_note }}</div>@endif

                @if($r->isPending())
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        @if($mayDecide)
                            <form method="POST" action="{{ route('approvals.disposal.approve', $r->id) }}" class="d-flex gap-2 flex-wrap {{ $rSteps->isEmpty() || $isLast ? 'js-approve' : '' }}" data-no="{{ $r->request_no }}">
                                @csrf
                                <input type="text" name="decision_note" class="form-control form-control-sm" style="width:220px" maxlength="500" placeholder="{{ __('Catatan (opsional)') }}">
                                @if($rSteps->isEmpty() || $isLast)
                                    <button class="btn btn-sm btn-success"><i class="bi bi-check2 me-1"></i>{{ __('Setujui & hapuskan') }}</button>
                                @else
                                    <button class="btn btn-sm btn-success"><i class="bi bi-check2 me-1"></i>{{ __('Setujui & teruskan') }}</button>
                                @endif
                            </form>
                            <form method="POST" action="{{ route('approvals.disposal.reject', $r->id) }}" class="d-flex gap-2 flex-wrap">
                                @csrf
                                <input type="text" name="decision_note" class="form-control form-control-sm" style="width:220px" maxlength="500" minlength="5" required placeholder="{{ __('Alasan penolakan') }}">
                                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg me-1"></i>{{ __('Tolak') }}</button>
                            </form>
                        @elseif($mine)
                            <span class="small text-muted align-self-center"><i class="bi bi-info-circle me-1"></i>{{ __('Pengajuan Anda — menunggu keputusan pengguna lain.') }}</span>
                            <form method="POST" action="{{ route('assets.disposals.requests.withdraw', $r->id) }}" class="m-0" onsubmit="return confirm(@js(__('Tarik pengajuan penghapusan ini?')))">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Tarik pengajuan') }}</button>
                            </form>
                        @elseif($curStep)
                            <span class="small text-muted"><i class="bi bi-hourglass-split me-1"></i>{{ __('Menunggu keputusan :p1.', ['p1' => $curStep->approver?->name ?? '—']) }}</span>
                        @else
                            <span class="small text-muted"><i class="bi bi-hourglass-split me-1"></i>{{ __('Menunggu keputusan penyetuju.') }}</span>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <div class="text-center text-muted py-5">
                <i class="bi bi-inbox" style="font-size:2rem"></i>
                <div class="mt-2">{{ $status === 'pending' ? __('Tidak ada pengajuan yang menunggu persetujuan.') : __('Belum ada pengajuan.') }}</div>
            </div>
        @endforelse
        @if($requests->hasPages())<div class="p-3">{{ $requests->links() }}</div>@endif
    </div>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.js-approve').forEach(function (f) {
    f.addEventListener('submit', function (e) {
        if (f.dataset.ok) return;
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: @json(__('Setujui penghapusan?')),
            text: @json(__('Aset akan langsung dihapuskan: dikembalikan dari pemegang, jadwal maintenance dibatalkan. Riwayat tetap tersimpan.')),
            showCancelButton: true, confirmButtonText: @json(__('Ya, setujui')), cancelButtonText: @json(__('Batal')),
            confirmButtonColor: '#16a34a', reverseButtons: true
        }).then(function (r) { if (r.isConfirmed) { f.dataset.ok = 1; f.querySelector('button').disabled = true; f.submit(); } });
    });
});
</script>
@endpush
