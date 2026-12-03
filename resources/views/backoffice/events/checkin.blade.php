@extends('backoffice.layouts.app')

@section('title', 'Check-in Event')

@section('content')
@include('backoffice.partials.style')
<style>
    .ci-stat { flex:1; min-width:90px; text-align:center; padding:10px 8px; border-radius:14px; background:#f1f5fb; }
    .ci-stat b { display:block; font-size:1.5rem; line-height:1.1; color:#0b2447; }
    .ci-stat small { font-size:.68rem; color:#8592a6; font-weight:800; text-transform:uppercase; letter-spacing:.06em; }
    #reader { width:100%; max-width:420px; margin:0 auto; border-radius:16px; overflow:hidden; background:#0b2447; }
    #reader video { border-radius:16px; }
    .ci-banner { border-radius:14px; padding:12px 14px; font-weight:700; display:flex; gap:10px; align-items:center; }
    .ci-banner i { font-size:1.4rem; }
    .ci-banner.ok { background:#dcfce7; color:#166534; }
    .ci-banner.warn { background:#fef3c7; color:#92400e; }
    .ci-banner.err { background:#fee2e2; color:#991b1b; }
    .ci-name { font-size:1.2rem; font-weight:800; color:#0b2447; }
    .lead-btn { flex:1; border:2px solid #dbe3ef; background:#fff; border-radius:12px; padding:10px 6px; font-weight:800; }
    .lead-btn.on { color:#fff; }
    .lead-btn[data-v="hot"].on { background:#dc2626; border-color:#dc2626; }
    .lead-btn[data-v="warm"].on { background:#f59e0b; border-color:#f59e0b; }
    .lead-btn[data-v="cold"].on { background:#0ea5e9; border-color:#0ea5e9; }
    .ci-recent li { padding:8px 0; border-bottom:1px solid rgba(15,27,45,.06); }
    .ci-recent li:last-child { border-bottom:0; }
</style>

<div class="container-xxl flex-grow-1 container-p-y" style="max-width:760px">
    @if(!$event)
        <div class="cms-card p-5 text-center text-muted">Belum ada event. Buat event dulu di <a href="{{ route('backoffice.events.index') }}">Event</a>.</div>
    @else
        <div class="cms-card p-3 p-md-4 mb-3">
            <form method="GET" class="d-flex gap-2 align-items-center flex-wrap">
                <span class="cms-badge"><i class="bi bi-qr-code-scan"></i> Check-in booth</span>
                <select name="event" class="form-select form-select-sm ms-auto" style="max-width:320px" onchange="this.form.submit()">
                    @foreach($events as $ev)
                        <option value="{{ $ev->id }}" @selected($ev->id === $event->id)>{{ $ev->is_open ? '● ' : '' }}{{ $ev->title }}</option>
                    @endforeach
                </select>
            </form>
            <div class="d-flex gap-2 mt-3">
                <div class="ci-stat"><b id="stChecked">{{ $stats['checked'] }}</b><small>Hadir</small></div>
                <div class="ci-stat"><b id="stTotal">{{ $stats['total'] }}</b><small>Pendaftar</small></div>
                <div class="ci-stat"><b id="stHot">{{ $stats['hot'] }}</b><small>🔥 Hot</small></div>
            </div>
        </div>

        <div class="cms-card p-3 p-md-4 mb-3">
            <div id="reader" hidden></div>
            <button type="button" class="btn btn-primary w-100 mt-2" id="btnCamera"><i class="bi bi-camera-fill me-1"></i> Scan pakai kamera</button>
            <form id="manualForm" class="input-group mt-2" autocomplete="off">
                <input type="text" id="manualCode" class="form-control text-uppercase" placeholder="Atau ketik kode tiket, mis. EV-7K3P9" maxlength="300">
                <button class="btn btn-outline-primary">Cek</button>
            </form>
        </div>

        <div class="cms-card p-3 p-md-4 mb-3" id="result" hidden>
            <div class="ci-banner" id="rBanner"></div>
            <div id="rBody" class="mt-3">
                <div class="ci-name" id="rName"></div>
                <div class="text-muted small" id="rJob"></div>
                <div class="small mt-2" id="rContact"></div>
                <div class="small text-muted mt-1" id="rMeta"></div>

                <hr>
                <div class="small fw-bold text-muted mb-2">Penilaian sales</div>
                <div class="d-flex gap-2 mb-2" id="leadBtns">
                    @foreach(\App\Models\EventRegistration::LEADS as $k => $l)
                        <button type="button" class="lead-btn" data-v="{{ $k }}">{{ $l['icon'] }} {{ $l['label'] }}</button>
                    @endforeach
                </div>
                <textarea id="rNote" class="form-control" rows="2" maxlength="2000" placeholder="Catatan: kebutuhan, jumlah aset, minat paket, jadwal demo…"></textarea>
                <div class="d-flex gap-2 mt-2 align-items-center">
                    <button type="button" class="btn btn-success" id="btnLead"><i class="bi bi-save me-1"></i> Simpan catatan</button>
                    <span class="small text-muted" id="leadSaved"></span>
                    <button type="button" class="btn btn-link btn-sm text-danger ms-auto" id="btnUndo">Batalkan check-in</button>
                </div>
            </div>
        </div>

        <div class="cms-card p-3 p-md-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <b class="text-dark">Check-in terakhir</b>
                <a href="{{ route('backoffice.events.registrations', ['event' => $event->id]) }}" class="small">Semua pendaftar →</a>
            </div>
            <ul class="list-unstyled mb-0 ci-recent small" id="recent">
                @forelse($recent as $r)
                    <li><b class="text-dark">{{ $r->name }}</b> · {{ $r->company_name }}
                        <span class="text-muted d-block">{{ $r->checked_in_at->format('H:i') }} · {{ $r->checkedInBy?->name ?? '-' }}
                            @if($r->lead_status) · {{ \App\Models\EventRegistration::LEADS[$r->lead_status]['icon'] }} {{ \App\Models\EventRegistration::LEADS[$r->lead_status]['label'] }}@endif
                        </span>
                    </li>
                @empty
                    <li class="text-muted" id="recentEmpty">Belum ada yang check-in.</li>
                @endforelse
            </ul>
        </div>
    @endif
</div>
@endsection

@section('js')
@if($event)
<script src="{{ asset('assets/vendor/html5-qrcode/html5-qrcode.min.js') }}"></script>
<script>
(function () {
    const scanUrl = @json(route('backoffice.events.checkin.scan'));
    const eventId = {{ $event->id }};
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const leads = @json(\App\Models\EventRegistration::LEADS);
    const $ = id => document.getElementById(id);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let current = null, lead = null, busy = false, lastCode = '', lastAt = 0;

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body || {})
        }).then(r => r.json().then(j => ({ status: r.status, j: j })));
    }

    function stats(s) {
        if (!s) return;
        $('stChecked').textContent = s.checked;
        $('stTotal').textContent = s.total;
        $('stHot').textContent = s.hot;
    }

    function banner(kind, icon, html) {
        const b = $('rBanner');
        b.className = 'ci-banner ' + kind;
        b.innerHTML = '<i class="bi ' + icon + '"></i><div>' + html + '</div>';
    }

    function setLead(v) {
        lead = v;
        document.querySelectorAll('.lead-btn').forEach(btn => btn.classList.toggle('on', btn.dataset.v === v));
    }

    function show(r) {
        current = r;
        $('rBody').hidden = !r;
        if (!r) return;
        $('rName').textContent = r.name;
        $('rJob').textContent = r.position + ' · ' + r.company_name;
        $('rContact').innerHTML = esc(r.email) + ' · ' + esc(r.phone);
        $('rMeta').textContent = r.ticket_code + ' · daftar ' + r.registered_at;
        $('rNote').value = r.sales_note || '';
        $('leadSaved').textContent = r.lead_by ? 'Terakhir oleh ' + r.lead_by : '';
        $('btnUndo').hidden = !r.checked_in_at;
        setLead(r.lead_status);
    }

    function addRecent(r) {
        $('recentEmpty')?.remove();
        const li = document.createElement('li');
        li.innerHTML = '<b class="text-dark">' + esc(r.name) + '</b> · ' + esc(r.company_name) +
            '<span class="text-muted d-block">' + esc((r.checked_in_at || '').slice(-5)) + ' · ' + esc(r.checked_in_by || '-') + '</span>';
        $('recent').prepend(li);
    }

    function feedback(ok) {
        try { navigator.vibrate && navigator.vibrate(ok ? 80 : [60, 60, 60]); } catch (e) {}
    }

    function submit(code) {
        code = String(code || '').trim();
        if (!code || busy) return;
        // QR yang sama terbaca berulang oleh kamera: abaikan 4 detik.
        if (code === lastCode && Date.now() - lastAt < 4000) return;
        lastCode = code; lastAt = Date.now();
        busy = true;

        post(scanUrl, { code: code, event_id: eventId }).then(function (res) {
            $('result').hidden = false;
            const j = res.j;
            if (!j.ok) {
                feedback(false);
                banner('err', 'bi-x-octagon-fill', esc(j.message || 'Tiket tidak valid.'));
                show(null);
                return;
            }
            stats(j.stats);
            show(j.registration);
            if (j.status === 'checked_in') {
                feedback(true);
                banner('ok', 'bi-check-circle-fill', 'Check-in berhasil · ' + esc(j.registration.name));
                addRecent(j.registration);
            } else {
                feedback(false);
                banner('warn', 'bi-exclamation-triangle-fill', 'Sudah check-in ' + esc(j.registration.checked_in_at) + ' oleh ' + esc(j.registration.checked_in_by || '-'));
            }
            $('result').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }).catch(function () {
            banner('err', 'bi-wifi-off', 'Gagal terhubung. Periksa koneksi lalu coba lagi.');
            $('result').hidden = false;
        }).finally(function () { busy = false; });
    }

    // ---------- kamera ----------
    let scanner = null, running = false;
    $('btnCamera').addEventListener('click', async function () {
        const btn = this;
        if (running) {
            await scanner.stop().catch(() => {});
            running = false; $('reader').hidden = true;
            btn.innerHTML = '<i class="bi bi-camera-fill me-1"></i> Scan pakai kamera';
            return;
        }
        if (typeof Html5Qrcode === 'undefined') return;
        $('reader').hidden = false;
        scanner = scanner || new Html5Qrcode('reader');
        try {
            await scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 240, height: 240 } }, txt => submit(txt), () => {});
            running = true;
            btn.innerHTML = '<i class="bi bi-stop-circle me-1"></i> Matikan kamera';
        } catch (err) {
            $('reader').hidden = true;
            Swal.fire({ icon: 'error', title: 'Kamera tidak bisa dibuka', text: 'Izinkan akses kamera di browser (halaman harus dibuka lewat https), atau ketik kode tiket.' });
        }
    });

    $('manualForm').addEventListener('submit', function (e) {
        e.preventDefault();
        lastCode = '';
        submit($('manualCode').value);
        $('manualCode').value = '';
    });

    // ---------- lead & catatan ----------
    document.querySelectorAll('.lead-btn').forEach(btn => btn.addEventListener('click', function () {
        setLead(lead === btn.dataset.v ? null : btn.dataset.v);
    }));

    $('btnLead').addEventListener('click', function () {
        if (!current) return;
        const btn = this;
        btn.disabled = true;
        post(current.urls.lead, { lead_status: lead, sales_note: $('rNote').value }).then(function (res) {
            if (!res.j.ok) throw new Error();
            show(res.j.registration);
            $('leadSaved').textContent = 'Tersimpan ✓';
        }).catch(function () {
            $('leadSaved').textContent = 'Gagal menyimpan';
        }).finally(function () { btn.disabled = false; });
    });

    $('btnUndo').addEventListener('click', function () {
        if (!current) return;
        Swal.fire({ icon: 'warning', title: 'Batalkan check-in?', text: current.name + ' akan kembali berstatus belum hadir.', showCancelButton: true, confirmButtonText: 'Ya, batalkan', cancelButtonText: 'Tidak', confirmButtonColor: '#dc2626', reverseButtons: true })
            .then(function (r) {
                if (!r.isConfirmed) return;
                post(current.urls.undo).then(function (res) {
                    stats(res.j.stats);
                    show(res.j.registration);
                    banner('warn', 'bi-arrow-counterclockwise', 'Check-in dibatalkan.');
                    lastCode = '';
                });
            });
    });
})();
</script>
@endif
@endsection
