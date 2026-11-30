@extends('dashboard.layouts.wrapper')

@section('title', __('Persetujuan Saya'))

@section('content')
@php
    $rp = fn ($v) => $v === null ? '—' : 'Rp' . number_format((float) $v, 0, ',', '.');
@endphp
<style>
    .ap-card { background:var(--bs-body-bg); border:1px solid rgba(15,27,45,.08); border-radius:16px; box-shadow:0 1px 2px rgba(15,27,45,.04), 0 8px 24px -16px rgba(15,27,45,.16); }
    .ap-tabs { display:flex; flex-wrap:wrap; gap:6px; }
    .ap-tabs a { font-size:.8rem; font-weight:700; padding:6px 12px; border-radius:999px; background:var(--bs-tertiary-bg, #f4f7fb); color:inherit; text-decoration:none; border:1px solid transparent; }
    .ap-tabs a.on { border-color:#1f5fbf; color:#1f5fbf; background:#e8f0fd; }
    .ap-item { border-top:1px solid rgba(15,27,45,.08); padding:16px 18px; }
    .ap-item:first-child { border-top:0; }
    .ap-kind { font-size:.68rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#1f5fbf; }
    .ap-grid { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:10px; margin-top:10px; }
    .ap-grid > div { background:var(--bs-tertiary-bg, #f4f7fb); border-radius:10px; padding:8px 12px; min-width:0; }
    .ap-grid small { display:block; font-size:.68rem; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:#8592a6; }
    @media (max-width: 767.98px) { .ap-grid { grid-template-columns:repeat(2, minmax(0,1fr)); } }
    .ap-steps { display:flex; flex-wrap:wrap; gap:6px; margin-top:10px; align-items:center; }
    .ap-step { font-size:.74rem; padding:5px 10px; border-radius:10px; background:var(--bs-tertiary-bg, #f4f7fb); border:1px solid rgba(15,27,45,.08); }
    .ap-step.approved { background:#dcfce7; border-color:#bbf7d0; color:#166534; }
    .ap-step.pending { background:#fef3c7; border-color:#fde68a; color:#92400e; }
    .ap-step.rejected { background:#fee2e2; border-color:#fecaca; color:#991b1b; }
    .ap-step.cancelled { opacity:.55; text-decoration:line-through; }
    .ap-step.me { box-shadow:0 0 0 2px #1f5fbf inset; }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="ap-card p-3 p-md-4 mb-4">
        <h4 class="mb-1 fw-bold"><i class="bi bi-check2-square me-1 text-primary"></i>{{ __('Persetujuan Saya') }}</h4>
        <div class="text-muted small">{{ __('Pengajuan yang menunggu keputusan Anda sesuai rantai atasan di struktur organisasi. Setelah Anda setujui, pengajuan diteruskan ke tahap berikutnya.') }}</div>
        <div class="ap-tabs mt-3">
            <a href="{{ route('approvals.index') }}" class="{{ $tab === 'pending' ? 'on' : '' }}">{{ __('Menunggu saya') }} · {{ $pendingCount }}</a>
            <a href="{{ route('approvals.index', ['tab' => 'history']) }}" class="{{ $tab === 'history' ? 'on' : '' }}">{{ __('Riwayat keputusan') }}</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-1"></i> {{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="ap-card">
        @forelse($steps as $step)
            @php
                $r = $step->approvable_type === $disposalType ? ($requests[$step->approvable_id] ?? null) : null;
                $a = $r ? ($assets[$r->asset_id] ?? null) : null;
                $chain = $r ? ($allSteps[$r->id] ?? collect()) : collect();
                $isLast = !$chain->contains(fn ($s) => $s->status === 'waiting');
            @endphp
            <div class="ap-item">
                @if($r)
                    <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                        <div>
                            <div class="ap-kind">{{ __('Penghapusan aset') }} · {{ __('Tahap :p1 dari :p2', ['p1' => $step->step_no, 'p2' => $chain->count()]) }}</div>
                            <div class="d-flex flex-wrap gap-2 align-items-center mt-1">
                                <b>{{ $r->request_no }}</b>
                                <span class="text-muted small">{{ __($r->typeLabel()) }}</span>
                            </div>
                            <div class="mt-1 fw-semibold">{{ $a ? $a->asset_code . ' · ' . $a->asset_name : __('Aset sudah dihapus') }}@if($a?->location)<span class="text-muted small fw-normal"> · {{ $a->location }}</span>@endif</div>
                            <div class="text-muted small mt-1">{{ __('Diajukan :p1 oleh :p2', ['p1' => $r->created_at?->translatedFormat('d M Y H:i'), 'p2' => ($r->requester?->name ?? '—') . ($r->requester?->job_title ? ' (' . $r->requester->job_title . ')' : '')]) }}</div>
                        </div>
                        @if($r->document_path)
                            <a href="{{ asset('storage/' . $r->document_path) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-text me-1"></i>{{ __('Berita acara') }}</a>
                        @endif
                    </div>

                    <div class="ap-grid">
                        <div><small>{{ __('Tanggal penghapusan') }}</small><b>{{ $r->disposal_date->translatedFormat('d M Y') }}</b></div>
                        <div><small>{{ __('Harga perolehan') }}</small><b>{{ $rp($a?->purchase_price) }}</b></div>
                        <div><small>{{ __('Perkiraan nilai buku') }}</small><b>{{ $rp($r->book_value) }}</b></div>
                        <div><small>{{ __('Hasil penjualan / ganti') }}</small><b>{{ $rp($r->proceeds) }}</b></div>
                    </div>

                    <div class="ap-steps">
                        @foreach($chain as $st)
                            <span class="ap-step {{ $st->status }} {{ (int) $st->id === (int) $step->id ? 'me' : '' }}" title="{{ $st->note }}">
                                <b>{{ __('Tahap :p1', ['p1' => $st->step_no]) }}</b> · {{ $st->approver?->name ?? '—' }}
                                @if($st->approver_level)<span class="opacity-75">({{ $st->approver_level }})</span>@endif
                            </span>
                            @if(!$loop->last)<i class="bi bi-chevron-right text-muted small"></i>@endif
                        @endforeach
                    </div>

                    @if($r->notes)<div class="small mt-2"><span class="text-muted">{{ __('Catatan pengaju:') }}</span> {{ $r->notes }}</div>@endif
                    @if($step->note)<div class="small mt-1"><span class="text-muted">{{ __('Catatan keputusan:') }}</span> {{ $step->note }}</div>@endif

                    @if($step->status === 'pending' && $r->isPending())
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <form method="POST" action="{{ route('approvals.disposal.approve', $r->id) }}" class="d-flex gap-2 flex-wrap {{ $isLast ? 'js-approve-final' : '' }}">
                                @csrf
                                <input type="text" name="decision_note" class="form-control form-control-sm" style="width:220px" maxlength="500" placeholder="{{ __('Catatan (opsional)') }}">
                                <button class="btn btn-sm btn-success"><i class="bi bi-check2 me-1"></i>{{ $isLast ? __('Setujui & hapuskan') : __('Setujui & teruskan') }}</button>
                            </form>
                            <form method="POST" action="{{ route('approvals.disposal.reject', $r->id) }}" class="d-flex gap-2 flex-wrap">
                                @csrf
                                <input type="text" name="decision_note" class="form-control form-control-sm" style="width:220px" maxlength="500" minlength="5" required placeholder="{{ __('Alasan penolakan') }}">
                                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg me-1"></i>{{ __('Tolak') }}</button>
                            </form>
                        </div>
                    @elseif($step->decided_at)
                        <div class="small mt-2 {{ $step->status === 'approved' ? 'text-success' : 'text-danger' }}">
                            <i class="bi {{ $step->status === 'approved' ? 'bi-check2-circle' : 'bi-x-circle' }} me-1"></i>
                            {{ $step->status === 'approved' ? __('Anda setujui :p1', ['p1' => $step->decided_at->translatedFormat('d M Y H:i')]) : __('Anda tolak :p1', ['p1' => $step->decided_at->translatedFormat('d M Y H:i')]) }}
                        </div>
                    @endif
                @elseif($step->approvable_type === $assetRequestType && ($ar = $assetRequests[$step->approvable_id] ?? null))
                    @php
                        $arChain = $assetRequestSteps[$ar->id] ?? collect();
                    @endphp
                    <div class="ap-kind">{{ __('Permintaan aset') }} · {{ __('Tahap :p1 dari :p2', ['p1' => $step->step_no, 'p2' => $arChain->count()]) }}</div>
                    <div class="d-flex flex-wrap gap-2 align-items-center mt-1">
                        <b>{{ $ar->request_no }}</b>
                        @if($ar->document_path)<a href="{{ asset('storage/' . $ar->document_path) }}" target="_blank" class="small"><i class="bi bi-paperclip"></i> {{ __('Lampiran') }}</a>@endif
                    </div>
                    <div class="mt-1 fw-semibold">{{ $ar->quantity }} × {{ $ar->item_name }}</div>
                    <div class="text-muted small mt-1">{{ __('Diajukan :p1 oleh :p2', ['p1' => $ar->created_at?->translatedFormat('d M Y H:i'), 'p2' => ($ar->requester?->name ?? '—') . ($ar->requester?->job_title ? ' (' . $ar->requester->job_title . ')' : '')]) }}</div>

                    <div class="ap-grid">
                        <div><small>{{ __('Kategori') }}</small><b>{{ $ar->category?->category_name ?? '—' }}</b></div>
                        <div><small>{{ __('Perkiraan total') }}</small><b>{{ $rp($ar->totalEstimate()) }}</b></div>
                        <div><small>{{ __('Cabang / lokasi') }}</small><b>{{ $ar->branch?->branch_name ?? '—' }}{{ $ar->location ? ' · ' . $ar->location : '' }}</b></div>
                        <div><small>{{ __('Dibutuhkan') }}</small><b>{{ $ar->needed_by?->translatedFormat('d M Y') ?? '—' }}</b></div>
                    </div>

                    <div class="ap-steps">
                        @foreach($arChain as $st)
                            <span class="ap-step {{ $st->status }} {{ (int) $st->id === (int) $step->id ? 'me' : '' }}" title="{{ $st->note }}"><b>{{ __('Tahap :p1', ['p1' => $st->step_no]) }}</b> · {{ $st->approver?->name ?? '—' }}@if($st->approver_level) <span class="opacity-75">({{ $st->approver_level }})</span>@endif</span>
                            @if(!$loop->last)<i class="bi bi-chevron-right text-muted small"></i>@endif
                        @endforeach
                    </div>

                    <div class="small mt-2"><span class="text-muted">{{ __('Alasan:') }}</span> {{ $ar->reason }}</div>
                    @if($step->note)<div class="small mt-1"><span class="text-muted">{{ __('Catatan keputusan:') }}</span> {{ $step->note }}</div>@endif

                    @if($step->status === 'pending' && $ar->isPending())
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <form method="POST" action="{{ route('asset-requests.approve', $ar->id) }}" class="d-flex gap-2 flex-wrap">
                                @csrf
                                <input type="text" name="decision_note" class="form-control form-control-sm" style="width:220px" maxlength="500" placeholder="{{ __('Catatan (opsional)') }}">
                                <button class="btn btn-sm btn-success"><i class="bi bi-check2 me-1"></i>{{ $arChain->contains(fn ($s) => $s->status === 'waiting') ? __('Setujui & teruskan') : __('Setujui') }}</button>
                            </form>
                            <form method="POST" action="{{ route('asset-requests.reject', $ar->id) }}" class="d-flex gap-2 flex-wrap">
                                @csrf
                                <input type="text" name="decision_note" class="form-control form-control-sm" style="width:220px" maxlength="500" minlength="5" required placeholder="{{ __('Alasan penolakan') }}">
                                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg me-1"></i>{{ __('Tolak') }}</button>
                            </form>
                        </div>
                    @elseif($step->decided_at)
                        <div class="small mt-2 {{ $step->status === 'approved' ? 'text-success' : 'text-danger' }}">
                            {{ $step->status === 'approved' ? __('Anda setujui :p1', ['p1' => $step->decided_at->translatedFormat('d M Y H:i')]) : __('Anda tolak :p1', ['p1' => $step->decided_at->translatedFormat('d M Y H:i')]) }}
                        </div>
                    @endif
                @else
                    <div class="text-muted small">{{ __('Pengajuan tidak ditemukan.') }}</div>
                @endif
            </div>
        @empty
            <div class="text-center text-muted py-5">
                <i class="bi bi-inbox" style="font-size:2rem"></i>
                <div class="mt-2">{{ $tab === 'pending' ? __('Tidak ada pengajuan yang menunggu keputusan Anda.') : __('Belum ada keputusan.') }}</div>
            </div>
        @endforelse
        @if($steps->hasPages())<div class="p-3">{{ $steps->links() }}</div>@endif
    </div>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.js-approve-final').forEach(function (f) {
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
