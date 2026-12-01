@extends('dashboard.layouts.wrapper')

@section('title', __('Keluhan (QR)'))

@section('content')
@php
    $statusClass = ['new' => 'bg-primary-subtle text-primary', 'in_progress' => 'bg-warning-subtle text-warning', 'resolved' => 'bg-success-subtle text-success', 'rejected' => 'bg-secondary-subtle text-secondary'];
    $total = $counts->sum();
@endphp
<style>
    .kc-card { background:var(--bs-body-bg); border:1px solid rgba(15,27,45,.08); border-radius:16px; box-shadow:0 1px 2px rgba(15,27,45,.04), 0 8px 24px -16px rgba(15,27,45,.16); }
    .kc-tabs { display:flex; flex-wrap:wrap; gap:6px; }
    .kc-tabs a { font-size:.8rem; font-weight:700; padding:6px 12px; border-radius:999px; background:var(--bs-tertiary-bg, #f4f7fb); color:inherit; text-decoration:none; border:1px solid transparent; }
    .kc-tabs a.on { border-color:#1f5fbf; color:#1f5fbf; background:#e8f0fd; }
    .kc-item { border-top:1px solid rgba(15,27,45,.08); padding:16px 18px; }
    .kc-item:first-child { border-top:0; }
    .kc-photo { width:84px; height:84px; object-fit:cover; border-radius:10px; border:1px solid rgba(15,27,45,.1); }
    .kc-unsafe { border-left:4px solid #d97706; }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="kc-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
            <div>
                <h4 class="mb-1 fw-bold"><i class="bi bi-megaphone me-1 text-primary"></i>{{ __('Keluhan (QR)') }}</h4>
                <div class="text-muted small">{{ __('Laporan keluhan & kondisi tidak aman dari QR yang ditempel di lokasi. Pelapor tidak perlu login dan bisa memantau statusnya; tanggapan Anda terlihat oleh pelapor.') }}</div>
            </div>
            @if($canManage)
                <a href="{{ route('complaints.points.index') }}" class="btn btn-outline-primary"><i class="bi bi-qr-code me-1"></i>{{ __('Titik QR') }}</a>
            @endif
        </div>
        <div class="kc-tabs mt-3">
            <a href="{{ route('complaints.index', array_filter(['kind' => $kind, 'branch_id' => $branchId])) }}" class="{{ $status === '' ? 'on' : '' }}">{{ __('Semua') }} · {{ $total }}</a>
            @foreach(\App\Models\Complaint::STATUSES as $code => $label)
                <a href="{{ route('complaints.index', array_filter(['status' => $code, 'kind' => $kind, 'branch_id' => $branchId])) }}" class="{{ $status === $code ? 'on' : '' }}">{{ __($label) }} · {{ (int) ($counts[$code] ?? 0) }}</a>
            @endforeach
        </div>
        <form method="GET" class="row g-2 mt-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="col-md-3">
                <select name="kind" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">{{ __('Semua jenis') }}</option>
                    @foreach(\App\Models\Complaint::KINDS as $code => $label)<option value="{{ $code }}" @selected($kind === $code)>{{ __($label) }}</option>@endforeach
                </select>
            </div>
            @if($branches->count())
                <div class="col-md-4">
                    <select name="branch_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">{{ __('Semua cabang') }}</option>
                        @include('dashboard.partials.branch-options', ['branches' => $branches, 'selected' => $branchId])
                    </select>
                </div>
            @endif
            <div class="col-md-3">
                <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="{{ __('Cari nomor / isi laporan') }}">
            </div>
        </form>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="kc-card">
        @forelse($complaints as $c)
            <div class="kc-item {{ $c->kind === 'unsafe' ? 'kc-unsafe' : '' }}">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <div class="d-flex gap-3">
                        @if($c->photo_path)
                            <a href="{{ asset('storage/' . $c->photo_path) }}" target="_blank"><img src="{{ asset('storage/' . $c->photo_path) }}" class="kc-photo" alt=""></a>
                        @endif
                        <div>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <b>{{ $c->ticket_no }}</b>
                                <span class="badge {{ $c->kind === 'unsafe' ? 'bg-warning text-dark' : 'bg-light text-dark' }}">{{ $c->kindLabel() }}</span>
                                <span class="badge {{ $statusClass[$c->status] ?? 'bg-light text-dark' }}">{{ $c->statusLabel() }}</span>
                            </div>
                            <div class="small text-muted mt-1">
                                <i class="bi bi-geo-alt"></i> {{ $c->branch?->branch_name }}@if($c->point) · {{ $c->point->name }}@endif
                                · {{ $c->created_at->translatedFormat('d M Y H:i') }}
                            </div>
                            <div class="mt-2" style="white-space:pre-line">{{ $c->description }}</div>
                            @if($c->reporter_name || $c->reporter_phone)
                                <div class="small text-muted mt-1"><i class="bi bi-person"></i> {{ $c->reporter_name ?: __('Tanpa nama') }}@if($c->reporter_phone) · <a href="tel:{{ $c->reporter_phone }}">{{ $c->reporter_phone }}</a>@endif</div>
                            @endif
                            @if($c->resolution_note)
                                <div class="small mt-2 p-2 rounded-2" style="background:var(--bs-tertiary-bg, #f4f7fb)"><b>{{ __('Tanggapan') }}:</b> {{ $c->resolution_note }} <span class="text-muted">— {{ $c->handler?->name }}</span></div>
                            @endif
                        </div>
                    </div>
                    <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#kcAct{{ $c->id }}"><i class="bi bi-pencil-square me-1"></i>{{ __('Tindak lanjut') }}</button>
                </div>
                <div class="collapse mt-2" id="kcAct{{ $c->id }}">
                    <form method="POST" action="{{ route('complaints.update', $c->id) }}" class="row g-2 p-3 rounded-3" style="background:var(--bs-tertiary-bg, #f4f7fb)">
                        @csrf
                        <div class="col-md-3">
                            <select name="status" class="form-select form-select-sm">
                                @foreach(['in_progress', 'resolved', 'rejected'] as $code)<option value="{{ $code }}" @selected($c->status === $code)>{{ __(\App\Models\Complaint::STATUSES[$code]) }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-7">
                            <input type="text" name="resolution_note" maxlength="2000" value="{{ $c->resolution_note }}" class="form-control form-control-sm" placeholder="{{ __('Tanggapan untuk pelapor, mis. "Sudah dipasang tanda lantai basah"') }}">
                        </div>
                        <div class="col-md-2 d-grid"><button class="btn btn-sm btn-primary">{{ __('Simpan') }}</button></div>
                    </form>
                </div>
            </div>
        @empty
            <div class="text-center text-muted py-5"><i class="bi bi-inbox fs-3 d-block mb-1"></i>{{ __('Belum ada laporan.') }}</div>
        @endforelse
    </div>
    <div class="mt-3">{{ $complaints->links() }}</div>
</div>
@endsection
