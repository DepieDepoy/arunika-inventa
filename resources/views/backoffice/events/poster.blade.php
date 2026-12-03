{{-- Poster QR ke form /event untuk dicetak & dipasang di booth (standee / meja). --}}
@php
    $url = route('event.show');
    $short = preg_replace('~^https?://~', '', $url);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Poster QR · {{ $event->title }}</title>
<link rel="stylesheet" href="{{ asset('assets/vendor/fonts/plus-jakarta-sans/plus-jakarta-sans.css') }}">
<link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    @page { size: A4 portrait; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "Plus Jakarta Sans", system-ui, sans-serif; color: #0f1b2d; background: #e9eef6; }
    .bar { display: flex; gap: 8px; justify-content: center; padding: 12px; }
    .bar button { font: inherit; font-weight: 700; padding: 10px 18px; border-radius: 10px; border: 0; background: #1f5fbf; color: #fff; cursor: pointer; }
    .bar select { font: inherit; padding: 8px; border-radius: 10px; }
    .poster { width: 210mm; min-height: 297mm; margin: 0 auto 24px; display: flex; flex-direction: column; align-items: center; text-align: center;
              padding: 18mm 16mm; color: #fff; background: linear-gradient(160deg,#0b2447 0%,#123271 45%,#1f5fbf 80%,#14b8a6 130%);
              -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .poster.a5 { width: 148mm; min-height: 210mm; padding: 12mm 10mm; }
    .logo { height: 14mm; filter: brightness(0) invert(1); }
    .kicker { margin-top: 10mm; font-size: 11pt; font-weight: 800; letter-spacing: .18em; text-transform: uppercase; color: #22d3ee; }
    .title { margin-top: 3mm; font-size: 30pt; font-weight: 800; line-height: 1.15; }
    .poster.a5 .title { font-size: 21pt; }
    .ev { margin-top: 3mm; font-size: 13pt; opacity: .85; }
    .qr { margin: 10mm 0 6mm; padding: 7mm; background: #fff; border-radius: 8mm; box-shadow: 0 10mm 20mm -10mm rgba(0,0,0,.5); }
    .qr img, .qr canvas { display: block; }
    .steps { display: grid; grid-template-columns: repeat(3, 1fr); gap: 5mm; width: 100%; margin-top: 4mm; font-size: 11pt; }
    .poster.a5 .steps { font-size: 9pt; gap: 3mm; }
    .steps div { background: rgba(255,255,255,.12); border-radius: 5mm; padding: 4mm 3mm; }
    .steps i { font-size: 18pt; color: #22d3ee; display: block; margin-bottom: 2mm; }
    .steps b { display: block; font-size: 1.15em; }
    .url { margin-top: auto; padding-top: 8mm; font-size: 12pt; font-weight: 700; }
    .booth { display: inline-block; margin-top: 4mm; padding: 2mm 6mm; border-radius: 99px; background: #fff; color: #0b2447; font-weight: 800; }
    @media print { body { background: #fff; } .bar { display: none; } .poster { margin: 0; } }
</style>
</head>
<body>
<div class="bar">
    <select id="size">
        <option value="a4">A4</option>
        <option value="a5">A5</option>
    </select>
    <button onclick="window.print()"><i class="bi bi-printer"></i> Cetak</button>
</div>
<style id="pageSize"></style>

<div class="poster">
    <img src="{{ asset('assets/images/brand/vasetra-logo.png') }}" class="logo" alt="Vasetra">
    <div class="kicker">Registrasi pengunjung</div>
    <div class="title">Scan untuk daftar<br>&amp; dapatkan tiket booth</div>
    <div class="ev">{{ $event->title }}</div>
    @if($event->booth)<div class="booth">Booth {{ $event->booth }}</div>@endif

    <div class="qr"><div id="qr"></div></div>

    <div class="steps">
        <div><i class="bi bi-qr-code-scan"></i><b>1. Scan</b>Pakai kamera HP</div>
        <div><i class="bi bi-pencil-square"></i><b>2. Isi data</b>Cukup 1 menit</div>
        <div><i class="bi bi-ticket-perforated"></i><b>3. Tunjukkan QR</b>Ke tim Vasetra</div>
    </div>

    <div class="url">{{ $short }}</div>
</div>

<script src="{{ asset('assets/vendor/qrcodejs/qrcode.min.js') }}"></script>
<script>
    function draw(size) {
        const box = document.getElementById('qr');
        box.innerHTML = '';
        new QRCode(box, { text: @json($url), width: size, height: size, colorDark: '#0b2447', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.M });
    }
    document.getElementById('size').addEventListener('change', function () {
        const a5 = this.value === 'a5';
        document.querySelector('.poster').classList.toggle('a5', a5);
        document.getElementById('pageSize').textContent = '@page { size: ' + (a5 ? 'A5' : 'A4') + ' portrait; margin: 0; }';
        draw(a5 ? 230 : 340);
    });
    draw(340);
</script>
</body>
</html>
