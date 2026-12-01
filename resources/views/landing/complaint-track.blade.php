{{-- Cek status laporan QR Keluhan (/lapor/tiket/{token}), link pribadi pelapor. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>{{ $complaint->ticket_no }} · {{ $entityName }}</title>
<meta name="theme-color" content="#0b2447">
@include('partials.favicon')
<link rel="stylesheet" href="{{ asset('assets/vendor/fonts/plus-jakarta-sans/plus-jakarta-sans.css') }}">
<link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
@include('landing.partials.complaint-style')
</head>
<body>
<div class="wrap">
    <header class="head">
        @if($logoUrl)<img src="{{ $logoUrl }}" alt="" class="logo">@endif
        <div>
            <div class="entity">{{ $entityName }}</div>
            <div class="place"><i class="bi bi-geo-alt-fill"></i> {{ $branchName }}@if($pointName) · {{ $pointName }}@endif</div>
        </div>
    </header>

    <div class="card">
        <div class="muted small">{{ __('Nomor laporan') }}</div>
        <div class="ticket">{{ $complaint->ticket_no }}</div>
        <span class="status {{ $complaint->status }}">{{ $complaint->statusLabel() }}</span>

        <div class="mt">
            <div class="row"><span class="muted">{{ __('Jenis') }}</span><b>{{ $complaint->kindLabel() }}</b></div>
            <div class="row"><span class="muted">{{ __('Dikirim') }}</span><span>{{ $complaint->created_at->translatedFormat('d M Y H:i') }}</span></div>
            @if($complaint->handled_at)
                <div class="row"><span class="muted">{{ __('Mulai ditangani') }}</span><span>{{ $complaint->handled_at->translatedFormat('d M Y H:i') }}</span></div>
            @endif
            @if($complaint->resolved_at)
                <div class="row"><span class="muted">{{ __('Selesai') }}</span><span>{{ $complaint->resolved_at->translatedFormat('d M Y H:i') }}</span></div>
            @endif
        </div>

        <div class="lbl">{{ __('Laporan Anda') }}</div>
        <div class="note">{{ $complaint->description }}</div>

        @if($complaint->resolution_note)
            <div class="lbl">{{ __('Tanggapan petugas') }}</div>
            <div class="note">{{ $complaint->resolution_note }}</div>
        @endif
    </div>

    <footer class="foot">{{ __('Didukung oleh') }} <b>Vasetra</b></footer>
</div>
</body>
</html>
