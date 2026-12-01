@extends('dashboard.layouts.wrapper')

@section('title', __('Konfirmasi Pekerjaan'))

@section('content')
@php
    $typeLabels = \App\Services\Maintenance\MaintenanceRequestNotifier::TYPE_LABELS;
    $statusClass = ['confirmed' => 'bg-success-subtle text-success', 'auto_confirmed' => 'bg-secondary-subtle text-secondary', 'rejected' => 'bg-danger-subtle text-danger', 'pending' => 'bg-warning-subtle text-warning'];
@endphp
<style>
    .mc-card { background:var(--bs-body-bg); border:1px solid rgba(15,27,45,.08); border-radius:16px; box-shadow:0 1px 2px rgba(15,27,45,.04), 0 8px 24px -16px rgba(15,27,45,.16); }
    .mc-item { border-top:1px solid rgba(15,27,45,.08); padding:16px 18px; }
    .mc-item:first-child { border-top:0; }
    .mc-kind { font-size:.68rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:#1f5fbf; }
    .mc-grid { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:10px; margin-top:10px; }
    .mc-grid > div { background:var(--bs-tertiary-bg, #f4f7fb); border-radius:10px; padding:8px 12px; min-width:0; }
    .mc-grid small { display:block; font-size:.68rem; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:#8592a6; }
    @media (max-width: 767.98px) { .mc-grid { grid-template-columns:repeat(2, minmax(0,1fr)); } }
    .mc-photos img { width:96px; height:72px; object-fit:cover; border-radius:8px; border:1px solid rgba(15,27,45,.1); }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="mc-card p-3 p-md-4 mb-4">
        <h4 class="mb-1 fw-bold"><i class="bi bi-person-check me-1 text-primary"></i>{{ __('Konfirmasi Pekerjaan') }}</h4>
        <div class="text-muted small">{{ __('Pekerjaan perbaikan untuk aset Anda yang sudah diselesaikan teknisi. Cek hasilnya, lalu pilih "Sesuai" atau "Belum beres". Konfirmasi Anda tercatat sebagai pengganti tanda tangan serah terima.') }}</div>
        @unless($enabled)
            <div class="alert alert-secondary small mt-3 mb-0">{{ __('Konfirmasi pelapor sedang tidak diwajibkan perusahaan. Pekerjaan yang masih menunggu tetap bisa Anda konfirmasi.') }}</div>
        @endunless
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <h6 class="fw-bold mb-2">{{ __('Menunggu konfirmasi Anda') }} · {{ $pending->count() }}</h6>
    <div class="mc-card mb-4">
        @forelse($pending as $r)
            @php $m = $r->maintenance; $checklist = $checklists[$r->id] ?? null; $photos = $m ? $m->photos->where('photo_type', 'after') : collect(); @endphp
            <div class="mc-item">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <div>
                        <div class="mc-kind">{{ __($typeLabels[$r->request_type] ?? 'Permintaan Lain') }} · #{{ $r->id }}</div>
                        <div class="fw-bold mt-1">{{ $r->asset?->asset_name ?? '—' }} <span class="text-muted small">{{ $r->asset?->asset_code }}</span></div>
                        <div class="small text-muted">{{ \Illuminate\Support\Str::limit($r->description, 160) }}</div>
                    </div>
                    <span class="badge bg-warning-subtle text-warning">{{ __('Dianggap sesuai otomatis :p1', ['p1' => $r->confirmation_due_at?->translatedFormat('d M Y H:i')]) }}</span>
                </div>

                <div class="mc-grid">
                    <div><small>{{ __('Teknisi') }}</small>{{ $r->handler?->name ?? '—' }}</div>
                    <div><small>{{ __('Selesai') }}</small>{{ $r->completed_at?->translatedFormat('d M Y H:i') ?? '—' }}</div>
                    <div class="text-truncate" style="grid-column:span 2"><small>{{ __('Tindakan') }}</small>{{ $m?->action_taken ?: '—' }}</div>
                </div>

                @if($checklist)
                    <div class="mt-3">@include('dashboard.maintenance.partials.checklist-result', ['checklist' => $checklist])</div>
                @endif

                @if($photos->count())
                    <div class="mc-photos d-flex flex-wrap gap-2 mt-3">
                        @foreach($photos as $photo)
                            <a href="{{ asset('storage/' . $photo->file_path) }}" target="_blank"><img src="{{ asset('storage/' . $photo->file_path) }}" alt=""></a>
                        @endforeach
                    </div>
                @endif

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <form method="POST" action="{{ route('maintenance.confirmations.confirm', $r->id) }}" onsubmit="return confirm(@js(__('Konfirmasi bahwa pekerjaan ini sudah sesuai?')))">
                        @csrf
                        <button class="btn btn-success btn-sm"><i class="bi bi-check2-circle me-1"></i>{{ __('Sesuai') }}</button>
                    </form>
                    <button class="btn btn-outline-danger btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#mcReject{{ $r->id }}"><i class="bi bi-x-circle me-1"></i>{{ __('Belum beres') }}</button>
                </div>
                <div class="collapse mt-2" id="mcReject{{ $r->id }}">
                    <form method="POST" action="{{ route('maintenance.confirmations.reject', $r->id) }}" class="p-3 rounded-3" style="background:var(--bs-tertiary-bg, #f4f7fb)">
                        @csrf
                        <label class="form-label small fw-bold" for="mcNote{{ $r->id }}">{{ __('Apa yang belum beres?') }}</label>
                        <textarea class="form-control form-control-sm" id="mcNote{{ $r->id }}" name="note" rows="2" minlength="5" maxlength="1000" required placeholder="{{ __('Contoh: AC masih tidak dingin setelah 1 jam dinyalakan') }}"></textarea>
                        <div class="small text-muted mt-1">{{ __('Request lanjutan dibuat otomatis dan teknisi diberi tahu.') }}</div>
                        <button class="btn btn-danger btn-sm mt-2"><i class="bi bi-send me-1"></i>{{ __('Kirim komplain') }}</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="text-center text-muted py-5"><i class="bi bi-check2-all fs-3 d-block mb-1"></i>{{ __('Tidak ada pekerjaan yang menunggu konfirmasi.') }}</div>
        @endforelse
    </div>

    @if($history->count())
        <h6 class="fw-bold mb-2">{{ __('Riwayat konfirmasi') }}</h6>
        <div class="mc-card">
            @foreach($history as $r)
                <div class="mc-item d-flex flex-wrap justify-content-between gap-2 align-items-center">
                    <div>
                        <div class="fw-semibold">{{ $r->asset?->asset_name ?? '—' }} <span class="text-muted small">#{{ $r->id }} · {{ __($typeLabels[$r->request_type] ?? 'Permintaan Lain') }}</span></div>
                        <div class="small text-muted">{{ __('Teknisi: :p1', ['p1' => $r->handler?->name ?? '—']) }} · {{ $r->confirmed_at?->translatedFormat('d M Y H:i') }}</div>
                        @if($r->confirmation_note)<div class="small text-danger">{{ $r->confirmation_note }}</div>@endif
                        @if($r->followUps->count())<div class="small text-muted">{{ __('Request lanjutan: :p1', ['p1' => $r->followUps->map(fn ($f) => '#' . $f->id)->implode(', ')]) }}</div>@endif
                    </div>
                    <span class="badge {{ $statusClass[$r->confirmation_status] ?? 'bg-light text-dark' }}">{{ __(\App\Models\MaintenanceRequest::CONFIRMATION_LABELS[$r->confirmation_status] ?? $r->confirmation_status) }}</span>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
