{{--
    Form pendaftaran pengunjung booth (/event, /en/event).
    Variabel: $locale, $event (event yang dibuka, atau null), $upcoming (event mendatang yang belum dibuka), $kiosk.
    - Pengunjung scan QR poster & isi di HP sendiri -> diarahkan ke halaman tiket QR.
    - Perangkat booth (/event?mode=booth): input besar, tanpa isian otomatis browser
      (perangkat dipakai bergantian), dan kembali ke form kosong otomatis setelah berhasil.
--}}
@php
    $en = $locale === 'en';
    $t = fn (string $id, string $eng) => $en ? $eng : $id;
    $kiosk = $kiosk ?? false;
    $selfUrl = route($en ? 'event.show.en' : 'event.show', $kiosk ? ['mode' => 'booth'] : []);
    $otherUrl = route($en ? 'event.show' : 'event.show.en');
    $registered = session()->has('registered');
    $info = $event ?? $upcoming;
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>{{ $event ? $event->title . ' · ' . $t('Registrasi', 'Registration') : $t('Registrasi Event', 'Event Registration') }} · Vasetra</title>
<meta name="theme-color" content="#0b2447">
@include('partials.favicon')
<link rel="stylesheet" href="{{ asset('assets/vendor/fonts/plus-jakarta-sans/plus-jakarta-sans.css') }}">
<link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    :root { --navy:#0b2447; --blue:#1f5fbf; --teal:#14b8a6; --cyan:#22d3ee; --ink:#0f1b2d; --muted:#5b6b82; --line:#dbe3ef; --err:#dc2626; }
    * { box-sizing:border-box; }
    html, body { height:100%; }
    body { margin:0; font-family:"Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color:var(--ink); background:#f3f6fb; -webkit-font-smoothing:antialiased; }
    a { color:inherit; }

    .shell { min-height:100vh; display:grid; grid-template-columns:minmax(340px, 5fr) 7fr; }

    /* ---------- Panel kiri: info event ---------- */
    .hero { position:relative; overflow:hidden; color:#fff; padding:clamp(28px, 4vw, 56px); display:flex; flex-direction:column;
            background:linear-gradient(150deg,#0b2447 0%,#123271 40%,#1f5fbf 75%,#14b8a6 125%); }
    .hero::before, .hero::after { content:""; position:absolute; border-radius:50%; filter:blur(2px); pointer-events:none; }
    .hero::before { width:520px; height:520px; right:-220px; top:-180px; background:radial-gradient(circle, rgba(34,211,238,.35), transparent 65%); }
    .hero::after { width:420px; height:420px; left:-160px; bottom:-160px; background:radial-gradient(circle, rgba(20,184,166,.35), transparent 65%); }
    .grid-dots { position:absolute; inset:0; opacity:.12; pointer-events:none;
                 background-image:radial-gradient(rgba(255,255,255,.9) 1px, transparent 1px); background-size:22px 22px;
                 mask-image:linear-gradient(180deg, transparent, #000 30%, #000 70%, transparent); }
    .hero > * { position:relative; z-index:1; }
    .brand { display:flex; align-items:center; justify-content:space-between; gap:12px; }
    .brand img { height:34px; filter:brightness(0) invert(1); }
    .lang { display:flex; gap:6px; }
    .lang a { display:inline-flex; align-items:center; gap:6px; padding:6px 10px; border-radius:999px; font-size:.78rem; font-weight:800; text-decoration:none; color:rgba(255,255,255,.75); border:1px solid rgba(255,255,255,.18); }
    .lang a.on { background:#fff; color:var(--navy); border-color:#fff; }
    .hero-body { margin:auto 0; padding:40px 0; }
    .kicker { display:inline-flex; align-items:center; gap:8px; font-size:.75rem; font-weight:800; letter-spacing:.14em; text-transform:uppercase; color:var(--cyan); }
    .kicker .pulse { width:8px; height:8px; border-radius:50%; background:#34d399; box-shadow:0 0 0 0 rgba(52,211,153,.7); animation:pulse 1.8s infinite; }
    @keyframes pulse { 70% { box-shadow:0 0 0 10px rgba(52,211,153,0); } 100% { box-shadow:0 0 0 0 rgba(52,211,153,0); } }
    .hero h1 { font-size:clamp(2rem, 4.2vw, 3.4rem); line-height:1.08; margin:14px 0 18px; letter-spacing:-.02em; }
    .hero p.lead { margin:0; color:rgba(255,255,255,.78); font-size:1.02rem; line-height:1.7; max-width:460px; }
    .facts { display:grid; gap:10px; margin-top:28px; max-width:460px; }
    .fact { display:flex; align-items:center; gap:14px; padding:12px 14px; border-radius:14px; background:rgba(255,255,255,.08); border:1px solid rgba(255,255,255,.12); backdrop-filter:blur(6px); }
    .fact i { width:40px; height:40px; flex:none; display:grid; place-items:center; border-radius:11px; background:rgba(255,255,255,.12); font-size:1.15rem; color:var(--cyan); }
    .fact small { display:block; font-size:.7rem; letter-spacing:.1em; text-transform:uppercase; color:rgba(255,255,255,.6); font-weight:700; }
    .fact b { font-size:1rem; }
    .booth { display:inline-flex; align-items:center; gap:10px; margin-top:22px; padding:10px 16px 10px 12px; border-radius:14px; background:#fff; color:var(--navy); font-weight:800; box-shadow:0 14px 30px -14px rgba(0,0,0,.45); }
    .booth span { display:grid; place-items:center; width:34px; height:34px; border-radius:10px; background:linear-gradient(135deg,var(--blue),var(--teal)); color:#fff; }
    .hero-foot { font-size:.78rem; color:rgba(255,255,255,.55); }

    /* ---------- Panel kanan: form ---------- */
    .side { display:flex; align-items:center; justify-content:center; padding:clamp(20px, 4vw, 56px); }
    .card { width:100%; max-width:680px; background:#fff; border:1px solid #e4eaf3; border-radius:24px; padding:clamp(22px, 3.4vw, 40px); box-shadow:0 30px 60px -36px rgba(15,27,45,.35); }
    .card h2 { margin:0; font-size:clamp(1.35rem, 2.2vw, 1.7rem); color:var(--navy); letter-spacing:-.01em; }
    .card .sub { margin:6px 0 24px; color:var(--muted); font-size:.95rem; }
    .fields { display:grid; grid-template-columns:1fr 1fr; gap:16px 18px; }
    .full { grid-column:1 / -1; }
    .field label { display:block; font-weight:700; font-size:.86rem; margin-bottom:7px; color:#1e2d44; }
    .field label em { color:var(--err); font-style:normal; }
    .control { position:relative; }
    .control i { position:absolute; left:15px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:1.05rem; pointer-events:none; transition:color .15s; }
    .control.area i { top:17px; transform:none; }
    .control input, .control textarea { width:100%; font:inherit; font-size:1rem; color:var(--ink); background:#f8fafd; border:1.5px solid var(--line); border-radius:13px; padding:14px 14px 14px 44px; transition:border-color .15s, box-shadow .15s, background .15s; }
    .control textarea { resize:vertical; min-height:92px; }
    .control input:focus, .control textarea:focus { outline:none; background:#fff; border-color:var(--blue); box-shadow:0 0 0 4px rgba(31,95,191,.14); }
    .control:focus-within i { color:var(--blue); }
    .field.has-err input, .field.has-err textarea { border-color:var(--err); background:#fff; }
    .field.has-err i { color:var(--err); }
    .err { color:var(--err); font-size:.82rem; margin-top:6px; display:flex; gap:6px; align-items:flex-start; }
    .alert { display:flex; gap:10px; align-items:flex-start; padding:13px 15px; border-radius:13px; background:#fef2f2; border:1px solid #fecaca; color:#991b1b; font-size:.9rem; margin-bottom:18px; }
    .consent { font-size:.8rem; color:var(--muted); margin:18px 0 0; line-height:1.6; }
    .consent a { color:var(--blue); }
    .cf-turnstile { margin-top:18px; }
    .btn { display:inline-flex; align-items:center; justify-content:center; gap:10px; width:100%; margin-top:18px; border:0; border-radius:14px; padding:16px 22px; font:inherit; font-size:1.05rem; font-weight:800; color:#fff; cursor:pointer;
           background:linear-gradient(120deg,#0b2447 0%,#1f5fbf 60%,#14b8a6 120%); box-shadow:0 16px 30px -16px rgba(31,95,191,.8); transition:transform .15s, box-shadow .15s, opacity .15s; }
    .btn:hover { transform:translateY(-1px); box-shadow:0 20px 34px -16px rgba(31,95,191,.9); }
    .btn[disabled] { opacity:.7; cursor:progress; transform:none; }
    .btn .spin { display:none; width:18px; height:18px; border:2.5px solid rgba(255,255,255,.4); border-top-color:#fff; border-radius:50%; animation:spin .7s linear infinite; }
    .btn[disabled] .spin { display:inline-block; }
    .btn[disabled] .bi { display:none; }
    @keyframes spin { to { transform:rotate(360deg); } }
    .btn-ghost { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:13px 20px; border-radius:13px; border:1.5px solid var(--line); background:#fff; color:var(--navy); font-weight:800; text-decoration:none; }

    /* ---------- Berhasil ---------- */
    .done { text-align:center; padding:12px 0; }
    .check { width:96px; height:96px; margin:0 auto 22px; border-radius:50%; display:grid; place-items:center; background:linear-gradient(135deg,#10b981,#14b8a6); box-shadow:0 18px 40px -16px rgba(16,185,129,.8); animation:pop .5s cubic-bezier(.2,1.6,.4,1) both; }
    .check svg { width:46px; height:46px; }
    .check path { stroke:#fff; stroke-width:4; fill:none; stroke-linecap:round; stroke-linejoin:round; stroke-dasharray:50; stroke-dashoffset:50; animation:draw .45s .3s ease-out forwards; }
    @keyframes pop { from { transform:scale(.4); opacity:0; } }
    @keyframes draw { to { stroke-dashoffset:0; } }
    .done h2 { font-size:clamp(1.5rem, 2.6vw, 2rem); }
    .done p { color:var(--muted); margin:10px auto 0; max-width:440px; line-height:1.7; }
    .done .btn { max-width:360px; }
    .bar { height:5px; border-radius:999px; background:#e8eef6; overflow:hidden; max-width:360px; margin:18px auto 8px; }
    .bar span { display:block; height:100%; width:100%; background:linear-gradient(90deg,var(--blue),var(--teal)); transform-origin:left; animation:shrink linear forwards; }
    @keyframes shrink { to { transform:scaleX(0); } }
    .tiny { font-size:.8rem; color:#94a3b8; }

    /* ---------- Belum tersedia ---------- */
    .closed { min-height:100vh; display:grid; place-items:center; padding:24px; position:relative; overflow:hidden; color:#fff;
              background:linear-gradient(150deg,#0b2447 0%,#123271 40%,#1f5fbf 78%,#14b8a6 130%); }
    .closed .card { max-width:560px; text-align:center; position:relative; z-index:1; color:var(--ink); }
    .closed .top { display:flex; justify-content:space-between; align-items:center; margin-bottom:26px; }
    .closed .top img { height:28px; }
    .closed .lang a { color:var(--muted); border-color:var(--line); }
    .closed .lang a.on { background:var(--navy); color:#fff; border-color:var(--navy); }
    .closed-icon { width:84px; height:84px; margin:0 auto 18px; border-radius:24px; display:grid; place-items:center; font-size:2.2rem; color:#fff; background:linear-gradient(135deg,var(--blue),var(--teal)); box-shadow:0 18px 36px -18px rgba(31,95,191,.9); animation:float 4s ease-in-out infinite; }
    @keyframes float { 50% { transform:translateY(-6px); } }
    .closed h1 { margin:0; font-size:clamp(1.4rem, 3vw, 1.9rem); color:var(--navy); }
    .closed p { color:var(--muted); line-height:1.7; margin:10px 0 0; }
    .next { margin:22px 0 0; padding:16px 18px; border-radius:16px; background:#f3f7fd; border:1px solid #e1e9f5; text-align:left; }
    .next small { font-size:.7rem; letter-spacing:.12em; text-transform:uppercase; font-weight:800; color:var(--teal); }
    .next b { display:block; font-size:1.08rem; color:var(--navy); margin:4px 0 8px; }
    .next div { display:flex; gap:8px; align-items:center; font-size:.9rem; color:#33445c; margin-top:4px; }
    .next i { color:var(--blue); }
    .actions { display:flex; gap:10px; justify-content:center; flex-wrap:wrap; margin-top:24px; }
    .actions .btn { width:auto; margin:0; padding:13px 20px; font-size:.95rem; }

    @media (max-width: 960px) {
        .shell { grid-template-columns:1fr; }
        .hero-body { padding:28px 0 8px; }
        .hero h1 { margin-top:10px; }
        .hero-foot { display:none; }
        .side { padding:0 14px 28px; margin-top:-8px; }
        .card { border-radius:20px; }
    }
    @media (max-width: 560px) {
        .fields { grid-template-columns:1fr; }
        .facts { margin-top:20px; }
    }
    @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation:none !important; transition:none !important; } .check path { stroke-dashoffset:0; } }
</style>
</head>
<body>

@if(!$event)
    {{-- ================= BELUM ADA EVENT YANG DIBUKA ================= --}}
    <main class="closed">
        <div class="grid-dots"></div>
        <div class="card">
            <div class="top">
                <a href="{{ route($en ? 'landing.en' : 'landing') }}"><img src="{{ asset('assets/images/brand/vasetra-logo.png') }}" alt="Vasetra"></a>
                <div class="lang">
                    <a href="{{ route('event.show') }}" class="{{ $en ? '' : 'on' }}" hreflang="id"><x-flag code="id" :width="18" /> ID</a>
                    <a href="{{ route('event.show.en') }}" class="{{ $en ? 'on' : '' }}" hreflang="en"><x-flag code="en" :width="18" /> EN</a>
                </div>
            </div>

            <div class="closed-icon"><i class="bi bi-calendar2-heart"></i></div>

            @if($upcoming)
                <h1>{{ $t('Sampai jumpa di event kami!', 'See you at our next event!') }}</h1>
                <p>{{ $t('Pendaftaran akan dibuka saat event berlangsung. Kunjungi booth kami untuk demo langsung Vasetra.', 'Registration opens during the event. Visit our booth for a live Vasetra demo.') }}</p>
                <div class="next">
                    <small>{{ $t('Event berikutnya', 'Next event') }}</small>
                    <b>{{ $upcoming->title }}</b>
                    @if($upcoming->dateLabel($locale))<div><i class="bi bi-calendar-event"></i> {{ $upcoming->dateLabel($locale) }}</div>@endif
                    @if($upcoming->venue)<div><i class="bi bi-geo-alt"></i> {{ $upcoming->venue }}</div>@endif
                    @if($upcoming->booth)<div><i class="bi bi-shop"></i> {{ $t('Booth', 'Booth') }} {{ $upcoming->booth }}</div>@endif
                </div>
            @else
                <h1>{{ $t('Belum ada event yang dibuka', 'No event is open yet') }}</h1>
                <p>{{ $t('Pendaftaran event Vasetra belum tersedia saat ini. Nantikan event kami berikutnya — sementara itu, kenali Vasetra lebih dekat.', "There's no Vasetra event open for registration right now. Stay tuned for our next one — meanwhile, get to know Vasetra.") }}</p>
            @endif

            <div class="actions">
                <a class="btn-ghost" href="{{ route($en ? 'landing.en' : 'landing') }}"><i class="bi bi-house"></i> {{ $t('Kenali Vasetra', 'Discover Vasetra') }}</a>
                <a class="btn" href="{{ route('register') }}"><i class="bi bi-rocket-takeoff"></i> {{ $t('Coba gratis', 'Try it free') }}</a>
            </div>
        </div>
    </main>
@else
    {{-- ================= EVENT DIBUKA ================= --}}
    <div class="shell">
        <aside class="hero">
            <div class="grid-dots"></div>
            <div class="brand">
                <img src="{{ asset('assets/images/brand/vasetra-logo.png') }}" alt="Vasetra">
                <div class="lang">
                    <a href="{{ route('event.show') }}" class="{{ $en ? '' : 'on' }}" hreflang="id"><x-flag code="id" :width="18" /> ID</a>
                    <a href="{{ route('event.show.en') }}" class="{{ $en ? 'on' : '' }}" hreflang="en"><x-flag code="en" :width="18" /> EN</a>
                </div>
            </div>

            <div class="hero-body">
                <span class="kicker"><span class="pulse"></span> {{ $t('Registrasi pengunjung', 'Visitor registration') }}</span>
                <h1>{{ $event->title }}</h1>
                <p class="lead">{{ $t('Terima kasih sudah mampir ke booth Vasetra! Isi data singkat ini dan tim kami akan menghubungi Anda untuk demo & informasi lengkap.', 'Thanks for visiting the Vasetra booth! Fill in this short form and our team will reach out with a demo and full details.') }}</p>

                <div class="facts">
                    @if($event->dateLabel($locale))
                        <div class="fact"><i class="bi bi-calendar-event"></i><div><small>{{ $t('Tanggal', 'Date') }}</small><b>{{ $event->dateLabel($locale) }}</b></div></div>
                    @endif
                    @if($event->venue)
                        <div class="fact"><i class="bi bi-geo-alt"></i><div><small>{{ $t('Lokasi', 'Venue') }}</small><b>{{ $event->venue }}</b></div></div>
                    @endif
                </div>
                @if($event->booth)
                    <div class="booth"><span><i class="bi bi-shop"></i></span> Booth {{ $event->booth }}</div>
                @endif
            </div>

            <div class="hero-foot">Vasetra · Asset Lifecycle Platform</div>
        </aside>

        <main class="side">
            <div class="card">
                @if($registered)
                    @php $who = (string) session('registered'); @endphp
                    <div class="done" id="done">
                        <div class="check"><svg viewBox="0 0 48 48"><path d="M13 25l8 8 15-17"/></svg></div>
                        <h2>{{ $who !== '' ? $t('Terima kasih, ', 'Thank you, ') . $who . '!' : $t('Terima kasih!', 'Thank you!') }}</h2>
                        @if($en)
                            <p>You're registered for <b>{{ $event->title }}</b>. The Vasetra team will be in touch soon.</p>
                        @else
                            <p>Pendaftaran Anda di <b>{{ $event->title }}</b> sudah kami terima. Tim Vasetra akan segera menghubungi Anda.</p>
                        @endif
                        @if(session('ticket_code'))
                            <p>{{ $t('Kode tiket', 'Ticket code') }}: <b style="letter-spacing:.08em">{{ session('ticket_code') }}</b> · {{ $t('tiket QR juga dikirim ke email.', 'the QR ticket was also sent by email.') }}</p>
                        @endif
                        <div class="bar"><span style="animation-duration:10s"></span></div>
                        <div class="tiny">{{ $t('Form kosong untuk pengunjung berikutnya akan muncul otomatis', 'A blank form for the next visitor will appear automatically') }}</div>
                        <a class="btn" href="{{ $selfUrl }}"><i class="bi bi-person-plus"></i> {{ $t('Daftarkan pengunjung berikutnya', 'Register next visitor') }}</a>
                    </div>
                @else
                    <h2>{{ $t('Data pengunjung', 'Visitor details') }}</h2>
                    <p class="sub">{{ $t('Hanya butuh 1 menit. Semua kolom wajib diisi.', 'Takes only a minute. All fields are required.') }}</p>

                    @error('form')<div class="alert"><i class="bi bi-exclamation-triangle"></i><span>{{ $message }}</span></div>@enderror

                    <form method="POST" action="{{ route($en ? 'event.store.en' : 'event.store') }}" id="regForm" autocomplete="off" novalidate>
                        @csrf
                        @if($kiosk)<input type="hidden" name="kiosk" value="1">@endif
                        {!! \App\Support\BotGuard::fields(false) !!}

                        @php
                            $fields = [
                                ['company_name', $t('Nama Perusahaan', 'Company Name'), 'bi-buildings', 'text', 'full', $t('PT Contoh Sejahtera', 'Acme Corp'), 150, 'organization'],
                                ['position', $t('Posisi / Jabatan', 'Position / Title'), 'bi-briefcase', 'text', '', $t('HR Manager', 'HR Manager'), 100, 'organization-title'],
                                ['name', $t('Nama', 'Full Name'), 'bi-person', 'text', '', $t('Nama lengkap', 'Your full name'), 120, 'name'],
                                ['address', $t('Alamat', 'Address'), 'bi-geo-alt', 'textarea', 'full', $t('Alamat kantor / perusahaan', 'Office / company address'), 500, 'street-address'],
                                ['email', 'Email', 'bi-envelope', 'email', '', 'nama@perusahaan.com', 191, 'email'],
                                ['phone', $t('No. Telp', 'Phone Number'), 'bi-telephone', 'tel', '', '0812 3456 7890', 30, 'tel'],
                            ];
                        @endphp

                        <div class="fields">
                            @foreach($fields as [$key, $label, $icon, $type, $span, $ph, $max, $ac])
                                <div class="field {{ $span }} {{ $errors->has($key) ? 'has-err' : '' }}">
                                    <label for="f-{{ $key }}">{{ $label }} <em>*</em></label>
                                    <div class="control {{ $type === 'textarea' ? 'area' : '' }}">
                                        <i class="bi {{ $icon }}"></i>
                                        @if($type === 'textarea')
                                            <textarea id="f-{{ $key }}" name="{{ $key }}" rows="2" maxlength="{{ $max }}" placeholder="{{ $ph }}" required>{{ old($key) }}</textarea>
                                        @else
                                            <input id="f-{{ $key }}" type="{{ $type }}" name="{{ $key }}" value="{{ old($key) }}" maxlength="{{ $max }}" placeholder="{{ $ph }}" required
                                                   autocomplete="off" data-ac="{{ $ac }}" @if($type === 'tel') inputmode="tel" @endif @if($type === 'email') inputmode="email" autocapitalize="off" spellcheck="false" @endif>
                                        @endif
                                    </div>
                                    @error($key)<div class="err"><i class="bi bi-exclamation-circle"></i> {{ $message }}</div>@enderror
                                </div>
                            @endforeach
                        </div>

                        {!! \App\Support\BotGuard::widget() !!}

                        <button class="btn" type="submit" id="regBtn"><span class="spin"></span><i class="bi bi-send"></i> {{ $t('Daftar sekarang', 'Register now') }}</button>

                        <p class="consent">
                            {{ $t('Dengan mendaftar, Anda setuju data ini digunakan Vasetra untuk menghubungi Anda terkait produk & layanan kami, sesuai', 'By registering, you agree that Vasetra may use this data to contact you about our products & services, in line with our') }}
                            <a href="{{ route($en ? 'legal.privacy.en' : 'legal.privacy') }}" target="_blank">{{ $t('Kebijakan Privasi', 'Privacy Policy') }}</a>.
                        </p>
                    </form>
                @endif
            </div>
        </main>
    </div>
@endif

<script>
(function () {
    var self = @json($selfUrl);

    // Setelah berhasil: kembali ke form kosong untuk pengunjung berikutnya.
    if (document.getElementById('done')) {
        setTimeout(function () { location.replace(self); }, 10000);
        return;
    }

    var form = document.getElementById('regForm');
    if (!form) return;

    // Cegah kirim dua kali.
    form.addEventListener('submit', function (e) {
        var empty = Array.prototype.find.call(form.querySelectorAll('[required]'), function (el) { return !el.value.trim(); });
        if (empty) { e.preventDefault(); empty.focus(); empty.closest('.field').classList.add('has-err'); return; }
        var btn = document.getElementById('regBtn');
        if (btn.disabled) { e.preventDefault(); return; }
        btn.disabled = true;
    });
    form.addEventListener('input', function (e) { var f = e.target.closest('.field'); if (f) f.classList.remove('has-err'); });

    // Fokus ke kolom pertama yang error / kolom pertama.
    var firstErr = form.querySelector('.has-err input, .has-err textarea');
    (firstErr || form.querySelector('input:not([type=hidden]):not([name=website])')).focus({ preventScroll: true });

    // Perangkat booth bisa terbuka seharian: muat ulang form yang belum disentuh
    // sebelum kedaluwarsa (batas form publik 3 jam).
    var opened = Date.now();
    setInterval(function () {
        var touched = Array.prototype.some.call(form.querySelectorAll('[required]'), function (el) { return el.value.trim() !== ''; });
        if (!touched && Date.now() - opened > 2 * 60 * 60 * 1000) location.replace(self);
    }, 60 * 1000);
})();
</script>
</body>
</html>
