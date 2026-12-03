{{--
    Tiket QR pendaftar event (/event/tiket/{token}, /en/event/ticket/{token}).
    Ditunjukkan ke tim Vasetra di booth untuk check-in. Link ini juga dikirim ke email.
    Variabel: $locale, $r (EventRegistration), $event.
--}}
@php
    $en = $locale === 'en';
    $t = fn (string $id, string $eng) => $en ? $eng : $id;
    $justRegistered = session('just_registered');
    $checked = $r->checked_in_at;
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>{{ $t('Tiket', 'Ticket') }} {{ $r->ticket_code }} · {{ $event->title }}</title>
<meta name="theme-color" content="#0b2447">
@include('partials.favicon')
<link rel="stylesheet" href="{{ asset('assets/vendor/fonts/plus-jakarta-sans/plus-jakarta-sans.css') }}">
<link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    :root { --navy:#0b2447; --blue:#1f5fbf; --teal:#14b8a6; --cyan:#22d3ee; --ink:#0f1b2d; --muted:#5b6b82; --line:#dbe3ef; --ok:#059669; }
    * { box-sizing:border-box; }
    body { margin:0; min-height:100vh; font-family:"Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color:var(--ink);
           background:linear-gradient(160deg,#0b2447 0%,#123271 45%,#1f5fbf 80%,#14b8a6 130%); -webkit-font-smoothing:antialiased;
           display:flex; align-items:flex-start; justify-content:center; padding:20px 16px 32px; }
    .wrap { width:100%; max-width:420px; }
    .top { display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; }
    .top img { height:30px; filter:brightness(0) invert(1); }
    .lang { display:flex; gap:6px; }
    .lang a { color:#fff; text-decoration:none; font-size:.78rem; font-weight:700; padding:5px 10px; border-radius:999px; border:1px solid rgba(255,255,255,.35); display:inline-flex; gap:5px; align-items:center; }
    .lang a.on { background:#fff; color:var(--navy); }
    .ticket { background:#fff; border-radius:24px; overflow:hidden; box-shadow:0 30px 60px -25px rgba(0,0,0,.55); }
    .head { padding:22px 22px 16px; text-align:center; }
    .ok { display:inline-flex; align-items:center; gap:8px; color:var(--ok); background:#ecfdf5; border-radius:999px; padding:6px 14px; font-weight:800; font-size:.85rem; margin-bottom:10px; }
    .head h1 { margin:0; font-size:1.25rem; color:var(--navy); letter-spacing:-.01em; }
    .head .ev { color:var(--muted); font-size:.88rem; margin-top:4px; }
    .qr { display:flex; justify-content:center; padding:6px 0 4px; }
    .qr #qr { padding:12px; border:2px solid var(--navy); border-radius:18px; background:#fff; }
    .qr #qr img, .qr #qr canvas { display:block; }
    .code { text-align:center; font-size:1.6rem; font-weight:800; letter-spacing:.14em; color:var(--navy); margin:10px 0 2px; }
    .code-sub { text-align:center; color:var(--muted); font-size:.78rem; }
    .cut { position:relative; border-top:2px dashed var(--line); margin:18px 0 0; }
    .cut::before, .cut::after { content:""; position:absolute; top:-13px; width:24px; height:24px; border-radius:50%; background:#16407f; }
    .cut::before { left:-12px; } .cut::after { right:-12px; }
    .who { padding:16px 22px 20px; }
    .who b { display:block; font-size:1.05rem; color:var(--navy); }
    .who span { color:var(--muted); font-size:.88rem; }
    .meta { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-top:14px; }
    .meta div { background:#f3f6fb; border-radius:12px; padding:8px 10px; font-size:.8rem; }
    .meta small { display:block; color:var(--muted); font-size:.68rem; text-transform:uppercase; letter-spacing:.08em; font-weight:700; }
    .status { margin:0 22px 22px; border-radius:14px; padding:12px 14px; font-size:.88rem; display:flex; gap:10px; align-items:flex-start; }
    .status.wait { background:#eff6ff; color:#1e3a8a; }
    .status.done { background:#ecfdf5; color:#065f46; }
    .status i { font-size:1.2rem; line-height:1; }
    .hint { color:rgba(255,255,255,.85); font-size:.8rem; text-align:center; margin-top:14px; line-height:1.6; }
</style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <img src="{{ asset('assets/images/brand/vasetra-logo.png') }}" alt="Vasetra">
        <div class="lang">
            <a href="{{ route('event.ticket', $r->ticket_token) }}" class="{{ $en ? '' : 'on' }}"><x-flag code="id" :width="16" /> ID</a>
            <a href="{{ route('event.ticket.en', $r->ticket_token) }}" class="{{ $en ? 'on' : '' }}"><x-flag code="en" :width="16" /> EN</a>
        </div>
    </div>

    <div class="ticket">
        <div class="head">
            @if($justRegistered)
                <div class="ok"><i class="bi bi-check-circle-fill"></i> {{ $t('Pendaftaran berhasil', 'Registration complete') }}</div>
            @endif
            <h1>{{ $t('Tiket kunjungan booth', 'Booth visit ticket') }}</h1>
            <div class="ev">{{ $event->title }}</div>
        </div>

        <div class="qr"><div id="qr"></div></div>
        <div class="code">{{ $r->ticket_code }}</div>
        <div class="code-sub">{{ $t('Tunjukkan QR ini ke tim Vasetra di booth', 'Show this QR to the Vasetra team at the booth') }}</div>

        <div class="cut"></div>
        <div class="who">
            <b>{{ $r->name }}</b>
            <span>{{ $r->position }} · {{ $r->company_name }}</span>
            <div class="meta">
                @if($event->dateLabel($locale))<div><small>{{ $t('Tanggal', 'Date') }}</small>{{ $event->dateLabel($locale) }}</div>@endif
                @if($event->booth)<div><small>Booth</small>{{ $event->booth }}</div>@endif
                @if($event->venue)<div style="grid-column:1/-1"><small>{{ $t('Lokasi', 'Venue') }}</small>{{ $event->venue }}</div>@endif
            </div>
        </div>

        @if($checked)
            <div class="status done"><i class="bi bi-patch-check-fill"></i>
                <div><b>{{ $t('Sudah check-in', 'Checked in') }}</b><br>{{ $checked->copy()->timezone(config('app.timezone'))->locale($locale)->translatedFormat('d M Y H:i') }}. {{ $t('Terima kasih sudah berkunjung!', 'Thanks for visiting!') }}</div>
            </div>
        @else
            <div class="status wait"><i class="bi bi-info-circle-fill"></i>
                <div>{{ $t('Simpan tiket ini: screenshot layar atau buka lagi dari email Anda.', 'Keep this ticket: take a screenshot or reopen it from your email.') }}</div>
            </div>
        @endif
    </div>

    <div class="hint">Vasetra · Asset Lifecycle Platform<br><a href="{{ route($en ? 'landing.en' : 'landing') }}" style="color:#fff">vasetra.com</a></div>
</div>

<script src="{{ asset('assets/vendor/qrcodejs/qrcode.min.js') }}"></script>
<script>
    new QRCode(document.getElementById('qr'), {
        text: @json($r->ticketUrl()),
        width: 220, height: 220,
        colorDark: '#0b2447', colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
    });
</script>
</body>
</html>
