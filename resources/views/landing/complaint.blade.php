{{--
    Form publik QR Keluhan (/lapor/{token}). Dibuka dari scan QR di HP, tanpa login.
    Variabel: $point, $company, $entityName, $branchName, $locationName, $logoUrl, $kinds, $available.
--}}
@php
    $sent = session('sent');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>{{ __('Lapor') }} · {{ $entityName }}</title>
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
            <div class="place"><i class="bi bi-geo-alt-fill"></i> {{ $branchName }}@if($locationName) · {{ $locationName }}@endif @if($point->name && $point->name !== $locationName) · {{ $point->name }}@endif</div>
        </div>
    </header>

    @if(!$available)
        <div class="card center">
            <i class="bi bi-slash-circle big muted"></i>
            <h1>{{ __('QR ini sedang tidak aktif') }}</h1>
            <p class="muted">{{ __('Silakan sampaikan laporan Anda langsung ke petugas di lokasi.') }}</p>
        </div>
    @elseif($sent)
        <div class="card center">
            <i class="bi bi-check-circle-fill big ok"></i>
            <h1>{{ __('Laporan terkirim') }}</h1>
            @if($sent !== '-')
                <p>{{ __('Nomor laporan Anda:') }}</p>
                <div class="ticket">{{ $sent }}</div>
                @if(session('track'))
                    <p class="muted small">{{ __('Simpan link berikut untuk melihat tindak lanjutnya:') }}</p>
                    <a class="btn" href="{{ session('track') }}"><i class="bi bi-search"></i> {{ __('Cek status laporan') }}</a>
                @endif
            @endif
            <p class="muted small mt">{{ __('Terima kasih. Laporan Anda sudah diteruskan ke petugas :p1.', ['p1' => $branchName]) }}</p>
            <a class="link" href="{{ route('complaints.public.show', $point->token) }}">{{ __('Kirim laporan lain') }}</a>
        </div>
    @else
        <form class="card" method="POST" action="{{ route('complaints.public.store', $point->token) }}" enctype="multipart/form-data" autocomplete="off">
            @csrf
            {!! \App\Support\BotGuard::fields(false) !!}
            <h1>{{ __('Sampaikan laporan') }}</h1>
            <p class="muted">{{ __('Keluhan fasilitas atau kondisi tidak aman di lokasi ini. Tidak perlu login.') }}</p>

            @if($errors->any())
                <div class="alert">{{ $errors->first() }}</div>
            @endif

            <label class="lbl">{{ __('Jenis laporan') }} <span class="req">*</span></label>
            <div class="kinds">
                @foreach($kinds as $value => $label)
                    <label class="kind {{ $value === 'unsafe' ? 'warn' : '' }}">
                        <input type="radio" name="kind" value="{{ $value }}" @checked(old('kind', 'complaint') === $value) required>
                        <span><i class="bi {{ ['complaint' => 'bi-chat-left-text', 'unsafe' => 'bi-exclamation-triangle', 'other' => 'bi-three-dots'][$value] ?? 'bi-dot' }}"></i> {{ __($label) }}</span>
                    </label>
                @endforeach
            </div>

            <label class="lbl" for="description">{{ __('Apa yang terjadi?') }} <span class="req">*</span></label>
            <textarea id="description" name="description" rows="4" minlength="10" maxlength="2000" required placeholder="{{ __('Contoh: Lantai licin dekat pintu toilet, belum ada tanda peringatan.') }}">{{ old('description') }}</textarea>

            <label class="lbl" for="photo">{{ __('Foto (opsional)') }}</label>
            <input id="photo" type="file" name="photo" accept="image/jpeg,image/png" capture="environment">

            <div class="grid">
                <div>
                    <label class="lbl" for="reporter_name">{{ __('Nama (opsional)') }}</label>
                    <input id="reporter_name" type="text" name="reporter_name" maxlength="120" value="{{ old('reporter_name') }}">
                </div>
                <div>
                    <label class="lbl" for="reporter_phone">{{ __('No. HP (opsional)') }}</label>
                    <input id="reporter_phone" type="tel" name="reporter_phone" maxlength="30" value="{{ old('reporter_phone') }}">
                </div>
            </div>

            {!! \App\Support\BotGuard::widget() !!}
            <button type="submit" class="btn full"><i class="bi bi-send-fill"></i> {{ __('Kirim laporan') }}</button>
            <p class="muted small center-text">{{ __('Kondisi darurat? Segera hubungi petugas keamanan / nomor darurat setempat.') }}</p>
        </form>
    @endif

    <footer class="foot">{{ __('Didukung oleh') }} <b>Vasetra</b></footer>
</div>
</body>
</html>
