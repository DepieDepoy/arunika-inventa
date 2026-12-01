{{-- Poster QR keluhan untuk dicetak & ditempel di lokasi. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>QR · {{ $point->name }}</title>
<link rel="stylesheet" href="{{ asset('assets/vendor/fonts/plus-jakarta-sans/plus-jakarta-sans.css') }}">
<link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    @page { size: A5 portrait; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "Plus Jakarta Sans", system-ui, sans-serif; color: #0f1b2d; background: #e9eef6; }
    .bar { display: flex; gap: 8px; justify-content: center; padding: 12px; }
    .bar button { font: inherit; font-weight: 700; padding: 10px 18px; border-radius: 10px; border: 0; background: #1f5fbf; color: #fff; cursor: pointer; }
    .bar select { font: inherit; padding: 8px; border-radius: 10px; }
    .poster { width: 148mm; min-height: 210mm; margin: 0 auto 24px; background: #fff; display: flex; flex-direction: column; align-items: center; text-align: center; padding: 14mm 12mm; }
    .poster.a4 { width: 210mm; min-height: 297mm; padding: 20mm; }
    .logo { max-height: 18mm; max-width: 60mm; object-fit: contain; margin-bottom: 4mm; }
    .entity { font-weight: 800; font-size: 13pt; }
    .place { color: #5b6b82; font-size: 10.5pt; margin-top: 1mm; }
    .title { margin-top: 8mm; font-size: 22pt; font-weight: 800; line-height: 1.15; color: #0b2447; }
    .poster.a4 .title { font-size: 30pt; }
    .sub { margin-top: 3mm; font-size: 11pt; color: #334155; }
    .qr { margin: 8mm 0 5mm; padding: 5mm; border: 2px solid #0b2447; border-radius: 6mm; }
    .qr img, .qr canvas { display: block; }
    .steps { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4mm; width: 100%; margin-top: 4mm; font-size: 9.5pt; }
    .steps div { background: #f1f5fb; border-radius: 4mm; padding: 3mm; }
    .steps i { font-size: 15pt; color: #1f5fbf; display: block; margin-bottom: 1mm; }
    .tags { margin-top: 5mm; font-size: 10pt; font-weight: 700; }
    .tags span { display: inline-block; padding: 1.5mm 4mm; border-radius: 99px; margin: 0 1mm; }
    .t1 { background: #eef4ff; color: #1f5fbf; }
    .t2 { background: #fff7ed; color: #b45309; }
    .url { margin-top: auto; padding-top: 6mm; font-size: 8pt; color: #94a3b8; word-break: break-all; }
    @media print { body { background: #fff; } .bar { display: none; } .poster { margin: 0; } }
</style>
</head>
<body>
<div class="bar">
    <select id="size" onchange="document.querySelector('.poster').classList.toggle('a4', this.value === 'a4'); document.getElementById('pageSize').textContent = '@page { size: ' + (this.value === 'a4' ? 'A4' : 'A5') + ' portrait; margin: 0; }'">
        <option value="a5">A5</option>
        <option value="a4">A4</option>
    </select>
    <button onclick="window.print()"><i class="bi bi-printer"></i> {{ __('Cetak') }}</button>
</div>
<style id="pageSize"></style>

<div class="poster">
    @if($logoUrl)<img src="{{ $logoUrl }}" class="logo" alt="">@endif
    <div class="entity">{{ $entityName }}</div>
    <div class="place">{{ $point->branch?->branch_name }}@if($point->location) · {{ $point->location->name }}@endif</div>

    <div class="title">{{ __('Ada yang perlu diperbaiki atau tidak aman?') }}</div>
    <div class="sub">{{ __('Scan QR ini & laporkan. Tanpa login, cukup 1 menit.') }}</div>

    <div class="qr"><div id="qr"></div></div>
    <div style="font-weight:800; font-size:13pt">{{ $point->name }}</div>

    <div class="tags"><span class="t1">{{ __('Keluhan fasilitas') }}</span><span class="t2">{{ __('Kondisi tidak aman') }}</span></div>

    <div class="steps">
        <div><i class="bi bi-qr-code-scan"></i>{{ __('Scan dengan kamera HP') }}</div>
        <div><i class="bi bi-camera"></i>{{ __('Tulis & lampirkan foto') }}</div>
        <div><i class="bi bi-check2-circle"></i>{{ __('Pantau statusnya') }}</div>
    </div>

    <div class="url">{{ $point->publicUrl() }}</div>
</div>

<script src="{{ asset('assets/vendor/qrcodejs/qrcode.min.js') }}"></script>
<script>
    new QRCode(document.getElementById('qr'), {
        text: @json($point->publicUrl()),
        width: 220, height: 220,
        correctLevel: QRCode.CorrectLevel.M,
    });
</script>
</body>
</html>
