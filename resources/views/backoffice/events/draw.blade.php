{{-- Layar undian doorprize (Backoffice > Undian) untuk ditayangkan di TV / laptop booth. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<title>Undian · {{ $event?->title ?? 'Event' }} · Vasetra</title>
@include('partials.favicon')
<link rel="stylesheet" href="{{ asset('assets/vendor/fonts/plus-jakarta-sans/plus-jakarta-sans.css') }}">
<link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    :root { --navy:#0b2447; --blue:#1f5fbf; --teal:#14b8a6; --cyan:#22d3ee; --gold:#fbbf24; }
    * { box-sizing:border-box; }
    html, body { height:100%; margin:0; }
    body { font-family:"Plus Jakarta Sans", system-ui, sans-serif; color:#fff; overflow:hidden;
           background:radial-gradient(circle at 20% 10%, #1f5fbf 0%, transparent 45%), radial-gradient(circle at 85% 90%, #14b8a6 0%, transparent 40%), #0b2447; }
    #confetti { position:fixed; inset:0; pointer-events:none; z-index:5; }
    .app { height:100%; display:grid; grid-template-columns:1fr 340px; }
    .stage { display:flex; flex-direction:column; padding:28px 40px; min-width:0; }
    .top { display:flex; align-items:center; gap:16px; }
    .top img { height:34px; filter:brightness(0) invert(1); }
    .top .ev { font-weight:800; font-size:1.05rem; opacity:.9; }
    .top a, .top button, .top select { margin-left:auto; color:#fff; background:rgba(255,255,255,.1); border:1px solid rgba(255,255,255,.25); border-radius:10px; padding:7px 12px; font:inherit; font-size:.85rem; text-decoration:none; cursor:pointer; }
    .top select option { color:#0b2447; }
    .top .gap { margin-left:8px; }
    .center { flex:1; display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; }
    .kicker { letter-spacing:.3em; text-transform:uppercase; color:var(--cyan); font-weight:800; font-size:clamp(.8rem, 1.4vw, 1.1rem); }
    .prize { font-size:clamp(1.6rem, 4vw, 3.2rem); font-weight:800; margin:8px 0 26px; color:var(--gold); text-shadow:0 4px 30px rgba(251,191,36,.35); min-height:1.2em; }
    .reel { width:min(900px, 92%); padding:clamp(20px, 4vw, 46px) 20px; border-radius:28px; background:rgba(255,255,255,.08); border:2px solid rgba(255,255,255,.18);
            box-shadow:0 30px 80px -30px rgba(0,0,0,.6), inset 0 0 60px rgba(34,211,238,.12); }
    .reel.win { border-color:var(--gold); box-shadow:0 0 0 6px rgba(251,191,36,.25), 0 30px 80px -30px rgba(0,0,0,.6); }
    .name { font-size:clamp(2rem, 6.5vw, 5.4rem); font-weight:800; line-height:1.1; letter-spacing:-.02em; min-height:1.1em; word-break:break-word; }
    .company { margin-top:10px; font-size:clamp(1rem, 2.2vw, 1.7rem); opacity:.85; min-height:1.3em; }
    .reel.spin .name { filter:blur(.6px); opacity:.9; }
    .congrats { margin-top:18px; font-size:clamp(1rem, 2vw, 1.5rem); font-weight:800; color:var(--gold); min-height:1.5em; }
    .controls { display:flex; gap:10px; flex-wrap:wrap; justify-content:center; align-items:center; margin-top:26px; }
    .controls input[type=text] { font:inherit; font-size:1rem; padding:12px 16px; border-radius:14px; border:0; min-width:260px; color:#0b2447; }
    .go { font:inherit; font-weight:800; font-size:1.15rem; padding:13px 30px; border-radius:14px; border:0; cursor:pointer; color:#0b2447;
          background:linear-gradient(135deg, var(--gold), #f59e0b); box-shadow:0 12px 30px -10px rgba(251,191,36,.6); }
    .go:disabled { opacity:.5; cursor:not-allowed; }
    .opt { font-size:.85rem; opacity:.85; display:flex; gap:6px; align-items:center; }
    .sel { font:inherit; font-size:.85rem; padding:6px 8px; border-radius:10px; border:0; color:#0b2447; }
    .go.stop { background:linear-gradient(135deg, #f87171, #dc2626); color:#fff; animation:pulse 1s infinite; }
    @keyframes pulse { 50% { transform:scale(1.04); } }
    .side .xls { display:inline-flex; gap:6px; align-items:center; margin-bottom:14px; color:#fff; text-decoration:none; font-size:.8rem; border:1px solid rgba(255,255,255,.3); border-radius:10px; padding:6px 10px; }
    .pool { margin-top:12px; font-size:.85rem; opacity:.7; }
    .err { margin-top:10px; color:#fecaca; font-weight:700; min-height:1.2em; }
    .side { background:rgba(0,0,0,.25); border-left:1px solid rgba(255,255,255,.1); padding:24px 18px; overflow-y:auto; }
    .side h3 { margin:0 0 14px; font-size:.8rem; letter-spacing:.2em; text-transform:uppercase; color:var(--cyan); }
    .w { background:rgba(255,255,255,.07); border-radius:14px; padding:12px 14px; margin-bottom:10px; }
    .w b { display:block; font-size:1rem; }
    .w .p { color:var(--gold); font-weight:800; font-size:.85rem; }
    .w small { opacity:.7; font-size:.75rem; display:block; margin-top:2px; }
    .w.void { opacity:.45; }
    .w.void b { text-decoration:line-through; }
    .w button { margin-top:6px; font:inherit; font-size:.72rem; color:#fff; background:transparent; border:1px solid rgba(255,255,255,.3); border-radius:8px; padding:3px 8px; cursor:pointer; }
    .empty { opacity:.6; font-size:.9rem; }
    body.tv .controls, body.tv .pool, body.tv .top a, body.tv .top select { display:none; }
    body.tv .app { grid-template-columns:1fr 300px; }
    @media (max-width: 900px) { body { overflow:auto; } .app { grid-template-columns:1fr; height:auto; } .stage { padding:20px; min-height:80vh; } }
</style>
</head>
<body>
<canvas id="confetti"></canvas>

@if(!$event)
    <div style="padding:60px;text-align:center">Belum ada event. <a style="color:#22d3ee" href="{{ route('backoffice.events.index') }}">Buat event</a>.</div>
@else
<div class="app">
    <section class="stage">
        <div class="top">
            <img src="{{ asset('assets/images/brand/vasetra-logo.png') }}" alt="Vasetra">
            <span class="ev">{{ $event->title }}@if($event->booth) · Booth {{ $event->booth }}@endif</span>
            <select onchange="location.href='?event='+this.value" title="Pilih event">
                @foreach($events as $ev)<option value="{{ $ev->id }}" @selected($ev->id === $event->id)>{{ $ev->title }}</option>@endforeach
            </select>
            <button type="button" class="gap" id="btnTv" title="Sembunyikan kontrol & layar penuh (Esc untuk keluar)"><i class="bi bi-fullscreen"></i> Mode TV</button>
            <a class="gap" href="{{ route('backoffice.events.index') }}"><i class="bi bi-x-lg"></i></a>
        </div>

        <div class="center">
            <div class="kicker">Undian Doorprize</div>
            <div class="prize" id="prizeLabel">&nbsp;</div>
            <div class="reel" id="reel">
                <div class="name" id="name">Siap diundi</div>
                <div class="company" id="company">Peserta: pengunjung yang sudah check-in</div>
            </div>
            <div class="congrats" id="congrats"></div>

            <div class="controls">
                <input type="text" id="prize" list="prizeList" maxlength="150" placeholder="Nama hadiah, mis. Voucher Rp500.000">
                <datalist id="prizeList">@foreach($prizes as $p)<option value="{{ $p }}">@endforeach</datalist>
                <button type="button" class="go" id="btnGo"><i class="bi bi-shuffle"></i> Mulai undian</button>
            </div>
            <div class="controls" style="margin-top:12px">
                <label class="opt">Mode
                    <select id="mode" class="sel">
                        <option value="manual">Manual: Mulai → Berhenti</option>
                        <option value="auto">Otomatis berhenti</option>
                    </select>
                </label>
                <label class="opt" id="durWrap">Durasi
                    <input type="number" id="duration" class="sel" min="2" max="60" value="6" style="width:70px"> detik
                </label>
                <label class="opt"><input type="checkbox" id="includeAll"> Ikutkan yang belum check-in</label>
            </div>
            <div class="pool" id="pool"></div>
            <div class="err" id="err"></div>
        </div>
    </section>

    <aside class="side">
        <h3><i class="bi bi-trophy-fill"></i> Pemenang</h3>
        <a class="xls" href="{{ route('backoffice.events.draw.export', ['event' => $event->id]) }}"><i class="bi bi-file-earmark-excel"></i> Export Excel</a>
        <div id="winners"></div>
    </aside>
</div>

<script>
(function () {
    const rollUrl = @json(route('backoffice.events.draw.roll'));
    const eventId = {{ $event->id }};
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let winners = @json($winners);
    let pool = @json($pool);
    const $ = id => document.getElementById(id);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let spinning = false;

    function post(url, body) {
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body || {}) })
            .then(r => r.json().then(j => ({ status: r.status, j: j })));
    }

    function renderPool() {
        const all = $('includeAll').checked;
        $('pool').textContent = 'Peserta tersisa: ' + (all ? pool.all + ' pendaftar' : pool.checked + ' yang sudah check-in');
        $('company').textContent = spinning ? $('company').textContent : (all ? 'Peserta: semua pendaftar' : 'Peserta: pengunjung yang sudah check-in');
    }

    function renderWinners() {
        if (!winners.length) { $('winners').innerHTML = '<div class="empty">Belum ada pemenang.</div>'; return; }
        $('winners').innerHTML = winners.map(w =>
            '<div class="w ' + (w.status === 'void' ? 'void' : '') + '">' +
                '<span class="p">' + esc(w.prize) + '</span>' +
                '<b>' + esc(w.name) + '</b>' +
                '<small>' + esc(w.company) + '</small>' +
                '<small>' + esc(w.time) + ' · dari ' + w.pool_size + ' peserta · ' + esc(w.ticket_code) + '</small>' +
                '<button type="button" data-void="' + esc(w.void_url) + '">' + (w.status === 'void' ? 'Pulihkan' : 'Hangus (tidak hadir)') + '</button>' +
            '</div>').join('');
    }

    $('winners').addEventListener('click', function (e) {
        const btn = e.target.closest('[data-void]');
        if (!btn) return;
        post(btn.dataset.void).then(res => {
            if (!res.j.ok) return;
            winners = winners.map(w => w.id === res.j.winner.id ? res.j.winner : w);
            renderWinners();
            if (res.j.winner.status === 'void') $('prize').value = res.j.winner.prize;
        });
    });

    // ---------- animasi gulungan nama ----------
    const namesUrl = @json(route('backoffice.events.draw.names'));
    let loopTimer = null, loopNames = [], loopIdx = 0, waitingStop = false;

    function showName(n) {
        $('name').textContent = n.name;
        $('company').textContent = n.company;
    }

    // Berputar terus dengan kecepatan tetap (mode manual, sampai tombol Berhenti).
    function startLoop(names) {
        loopNames = names; loopIdx = 0;
        $('reel').classList.add('spin');
        loopTimer = setInterval(() => showName(loopNames[loopIdx++ % loopNames.length]), 55);
    }
    function stopLoop() { clearInterval(loopTimer); loopTimer = null; }

    // Melambat selama `total` ms lalu berhenti di pemenang.
    function spin(reel, winner, total) {
        return new Promise(resolve => {
            const names = reel.length ? reel : [{ name: winner.name, company: winner.company }];
            const start = performance.now();
            let i = loopIdx, last = 0;
            $('reel').classList.add('spin');
            (function tick(now) {
                const t = Math.min(1, (now - start) / total);
                const interval = 55 + Math.pow(t, 3) * 420; // makin lama makin pelan
                if (now - last >= interval) {
                    last = now;
                    showName(names[i++ % names.length]);
                }
                if (t < 1) requestAnimationFrame(tick);
                else {
                    $('reel').classList.remove('spin');
                    $('name').textContent = winner.name;
                    $('company').textContent = winner.company + (winner.position ? ' · ' + winner.position : '');
                    resolve();
                }
            })(start);
        });
    }

    function setButton(state) {
        const b = $('btnGo');
        b.classList.toggle('stop', state === 'stop');
        b.disabled = state === 'busy';
        b.innerHTML = state === 'stop' ? '<i class="bi bi-stop-fill"></i> Berhenti!' : '<i class="bi bi-shuffle"></i> Mulai undian';
    }

    function fail(msg) {
        stopLoop();
        $('reel').classList.remove('spin');
        $('err').textContent = msg;
        spinning = false; waitingStop = false;
        setButton('idle');
        renderPool();
    }

    // Undi di server lalu animasi berhenti di pemenang.
    function rollAndLand(prize, slowdownMs) {
        setButton('busy');
        return post(rollUrl, { event_id: eventId, prize: prize, include_all: $('includeAll').checked }).then(res => {
            if (!res.j.ok) return fail(res.j.message || (res.j.errors ? Object.values(res.j.errors)[0][0] : 'Undian gagal.'));
            pool = res.j.pool;
            const reel = loopNames.length ? loopNames : res.j.reel;
            stopLoop();
            return spin(reel, res.j.winner, slowdownMs).then(() => {
                $('reel').classList.add('win');
                $('congrats').textContent = '🎉 Selamat! Pemenang ' + res.j.winner.prize;
                confetti();
                winners.unshift(res.j.winner);
                renderWinners();
                spinning = false; waitingStop = false;
                setButton('idle');
                renderPool();
            });
        }).catch(() => fail('Gagal terhubung. Periksa koneksi lalu coba lagi.'));
    }

    $('btnGo').addEventListener('click', function () {
        // Mode manual: klik kedua = Berhenti.
        if (waitingStop) {
            waitingStop = false;
            rollAndLand($('prize').value.trim(), 2600);
            return;
        }
        if (spinning) return;

        const prize = $('prize').value.trim();
        $('err').textContent = '';
        if (!prize) { $('err').textContent = 'Isi nama hadiah dulu.'; $('prize').focus(); return; }

        spinning = true;
        loopNames = [];
        $('congrats').textContent = '';
        $('reel').classList.remove('win');
        $('prizeLabel').textContent = prize;

        if ($('mode').value === 'auto') {
            const secs = Math.max(2, Math.min(60, Number($('duration').value) || 6));
            setButton('busy');
            // Putar cepat dulu, lalu melambat ±40% waktu terakhir.
            fetch(namesUrl + '?event_id=' + eventId + '&include_all=' + ($('includeAll').checked ? 1 : 0), { headers: { 'Accept': 'application/json' } })
                .then(r => r.json()).then(j => {
                    if (!j.names || !j.names.length) return fail('Tidak ada peserta yang bisa diundi.');
                    startLoop(j.names);
                    setTimeout(() => rollAndLand(prize, secs * 400), secs * 600);
                }).catch(() => fail('Gagal terhubung. Periksa koneksi lalu coba lagi.'));
            return;
        }

        // Manual: berputar terus sampai Berhenti.
        setButton('busy');
        fetch(namesUrl + '?event_id=' + eventId + '&include_all=' + ($('includeAll').checked ? 1 : 0), { headers: { 'Accept': 'application/json' } })
            .then(r => r.json()).then(j => {
                if (!j.names || !j.names.length) return fail($('includeAll').checked ? 'Tidak ada peserta tersisa.' : 'Belum ada peserta yang check-in (atau semua sudah diundi). Centang "Ikutkan yang belum check-in" bila perlu.');
                startLoop(j.names);
                waitingStop = true;
                setButton('stop');
            }).catch(() => fail('Gagal terhubung. Periksa koneksi lalu coba lagi.'));
    });

    // Pengaturan diingat di perangkat ini.
    try {
        const saved = JSON.parse(localStorage.getItem('vsDrawSettings') || '{}');
        if (saved.mode) $('mode').value = saved.mode;
        if (saved.duration) $('duration').value = saved.duration;
    } catch (e) {}
    function saveSettings() {
        $('durWrap').style.display = $('mode').value === 'auto' ? '' : 'none';
        try { localStorage.setItem('vsDrawSettings', JSON.stringify({ mode: $('mode').value, duration: $('duration').value })); } catch (e) {}
    }
    $('mode').addEventListener('change', saveSettings);
    $('duration').addEventListener('change', saveSettings);
    saveSettings();

    $('includeAll').addEventListener('change', renderPool);
    document.addEventListener('keydown', e => {
        if (e.code === 'Space' && document.activeElement !== $('prize')) { e.preventDefault(); $('btnGo').click(); }
        if (e.key === 'Enter' && document.activeElement === $('prize')) $('btnGo').click();
    });

    // ---------- mode TV (layar penuh, kontrol disembunyikan) ----------
    $('btnTv').addEventListener('click', () => {
        document.body.classList.add('tv');
        document.documentElement.requestFullscreen?.().catch(() => {});
    });
    document.addEventListener('fullscreenchange', () => { if (!document.fullscreenElement) document.body.classList.remove('tv'); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') document.body.classList.remove('tv'); });

    // ---------- confetti ----------
    const cv = $('confetti'), ctx = cv.getContext('2d');
    let parts = [], running = false;
    function resize() { cv.width = innerWidth; cv.height = innerHeight; }
    addEventListener('resize', resize); resize();
    function confetti() {
        const colors = ['#fbbf24', '#22d3ee', '#14b8a6', '#ffffff', '#f472b6', '#60a5fa'];
        for (let i = 0; i < 220; i++) {
            parts.push({ x: innerWidth / 2 + (Math.random() - .5) * 200, y: innerHeight * .45, vx: (Math.random() - .5) * 18, vy: -Math.random() * 18 - 6,
                         s: 6 + Math.random() * 8, r: Math.random() * 6, vr: (Math.random() - .5) * .3, c: colors[i % colors.length], life: 0 });
        }
        if (!running) { running = true; requestAnimationFrame(draw); }
    }
    function draw() {
        ctx.clearRect(0, 0, cv.width, cv.height);
        parts = parts.filter(p => p.y < cv.height + 40 && p.life < 400);
        parts.forEach(p => {
            p.vy += .35; p.vx *= .99; p.x += p.vx; p.y += p.vy; p.r += p.vr; p.life++;
            ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.r); ctx.fillStyle = p.c; ctx.fillRect(-p.s / 2, -p.s / 4, p.s, p.s / 2); ctx.restore();
        });
        if (parts.length) requestAnimationFrame(draw); else { running = false; ctx.clearRect(0, 0, cv.width, cv.height); }
    }

    renderWinners();
    renderPool();
})();
</script>
@endif
</body>
</html>
