@extends('dashboard.layouts.wrapper')

@section('title', __('Upload Foto Massal'))

@push('styles')
<style>
    .pu-drop { border:2px dashed rgba(31,95,191,.35); border-radius:16px; padding:34px 20px; text-align:center; background:rgba(31,95,191,.03); transition:background .15s, border-color .15s; }
    .pu-drop.is-over { background:rgba(31,95,191,.09); border-color:#1f5fbf; }
    .pu-drop i.big { font-size:2.6rem; color:#1f5fbf; }
    .pu-tree { font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size:.8rem; background:var(--bs-tertiary-bg, #f6f8fb); border-radius:12px; padding:12px 14px; line-height:1.65; white-space:pre; overflow-x:auto; }
    .pu-step { display:flex; gap:10px; align-items:flex-start; font-size:.88rem; }
    .pu-step b.n { flex:none; width:24px; height:24px; border-radius:50%; display:grid; place-items:center; background:#1f5fbf; color:#fff; font-size:.75rem; }
    .pu-stat { border:1px solid rgba(15,27,45,.08); border-radius:12px; padding:10px 14px; min-width:130px; }
    .pu-stat b { display:block; font-size:1.35rem; line-height:1.2; }
    .pu-stat small { color:#8592a6; font-size:.74rem; text-transform:uppercase; letter-spacing:.05em; font-weight:700; }
    .pu-chip { font-size:.7rem; font-weight:800; padding:3px 9px; border-radius:999px; white-space:nowrap; }
    .pu-ok { background:#dcfce7; color:#166534; } .pu-warn { background:#fef3c7; color:#92400e; } .pu-bad { background:#fee2e2; color:#991b1b; } .pu-mute { background:#eef2f7; color:#4b5a6e; }
    .pu-progress { height:12px; border-radius:999px; }
    #puTable td { vertical-align:middle; }
    .pu-hidden { display:none !important; }
</style>
@endpush

@section('content')
<div class="content-wrapper">
<div class="container-xxl flex-grow-1 container-p-y">
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="mb-0">{{ __('Upload Foto Massal') }}</h5>
            <small class="text-muted">{{ __('Upload foto banyak aset sekaligus dari satu folder. Foto otomatis masuk ke aset sesuai kode asetnya.') }}</small>
        </div>
        <a href="{{ route('assets.index') }}" class="btn btn-light"><i class="fas fa-arrow-left me-1"></i> {{ __('Kembali') }}</a>
    </div>

    <div class="card-body">
        {{-- ================= PETUNJUK ================= --}}
        <div class="row g-4 mb-4" id="puGuide">
            <div class="col-lg-6">
                <h6 class="fw-bold mb-3">{{ __('Cara menyiapkan folder') }}</h6>
                <div class="d-grid gap-2">
                    <div class="pu-step"><b class="n">1</b><span>{{ __('Buat satu folder induk, misalnya "Foto Aset".') }}</span></div>
                    <div class="pu-step"><b class="n">2</b><span>{!! __('Di dalamnya buat sub-folder dengan nama <b>persis kode aset</b>, misalnya AST-000123.') !!}</span></div>
                    <div class="pu-step"><b class="n">3</b><span>{!! __('Masukkan foto ke sub-folder itu. <b>Nama file foto bebas.</b>') !!}</span></div>
                    <div class="pu-step"><b class="n">4</b><span>{{ __('Pilih atau tarik folder induk ke kotak di bawah, cek pratinjau, lalu klik Upload.') }}</span></div>
                </div>
                <div class="small text-muted mt-3">
                    <i class="bi bi-info-circle me-1"></i>
                    {{ __('Format JPG/PNG, maksimal :p1 MB per foto dan :p2 foto per aset (termasuk foto yang sudah ada). Foto disimpan dengan nama acak di penyimpanan perusahaan, sama seperti upload biasa.', ['p1' => $maxMb, 'p2' => $maxPhotos]) }}
                </div>
            </div>
            <div class="col-lg-6">
                <h6 class="fw-bold mb-3">{{ __('Contoh susunan folder') }}</h6>
<div class="pu-tree">📁 Foto Aset
 ├─ 📁 AST-000123
 │   ├─ IMG_2041.jpg
 │   ├─ tampak depan.jpg
 │   └─ serial number.png
 ├─ 📁 AST-000124
 │   └─ WhatsApp Image 2026-11-30.jpg
 └─ 📁 AST-000125
     └─ foto1.jpg</div>
                <div class="small text-muted mt-2">{{ __('Bisa juga tanpa sub-folder: beri nama file sesuai kode, misalnya AST-000123.jpg, AST-000123_2.jpg.') }}</div>
            </div>
        </div>

        {{-- ================= PILIH FOLDER ================= --}}
        <div class="pu-drop" id="puDrop">
            <i class="bi bi-folder2-open big"></i>
            <div class="fw-bold mt-2">{{ __('Tarik folder ke sini') }}</div>
            <div class="text-muted small mb-3">{{ __('atau') }}</div>
            <div class="d-flex gap-2 justify-content-center flex-wrap">
                <label class="btn btn-primary mb-0"><i class="bi bi-folder-plus me-1"></i> {{ __('Pilih folder') }}
                    <input type="file" id="puFolder" webkitdirectory directory multiple hidden>
                </label>
                <label class="btn btn-outline-primary mb-0"><i class="bi bi-images me-1"></i> {{ __('Pilih file foto') }}
                    <input type="file" id="puFiles" accept=".jpg,.jpeg,.png" multiple hidden>
                </label>
            </div>
            <div class="small text-muted mt-3">{{ __('Penyimpanan terpakai: :p1 dari :p2', ['p1' => \App\Services\CompanyStorage::formatBytes($storageUsed), 'p2' => \App\Services\CompanyStorage::formatBytes($storageLimit)]) }}</div>
        </div>

        <div class="text-center py-4 pu-hidden" id="puScanning"><span class="spinner-border spinner-border-sm me-2"></span> {{ __('Mencocokkan kode aset...') }}</div>

        {{-- ================= PRATINJAU & PROGRES ================= --}}
        <div class="pu-hidden" id="puPreview">
            <div class="d-flex gap-2 flex-wrap mb-3" id="puStats"></div>

            <div class="pu-hidden mb-3" id="puProgressBox">
                <div class="d-flex justify-content-between small mb-1"><span id="puProgressText"></span><span id="puProgressPct">0%</span></div>
                <div class="progress pu-progress"><div class="progress-bar progress-bar-striped progress-bar-animated" id="puBar" style="width:0%"></div></div>
            </div>

            <div class="alert alert-success pu-hidden" id="puDone"></div>
            <div class="alert alert-danger pu-hidden" id="puFatal"></div>

            <div class="d-flex gap-2 flex-wrap mb-3">
                <button type="button" class="btn btn-primary" id="puStart"><i class="bi bi-cloud-upload me-1"></i> <span></span></button>
                <button type="button" class="btn btn-outline-danger pu-hidden" id="puStop"><i class="bi bi-stop-circle me-1"></i> {{ __('Hentikan') }}</button>
                <button type="button" class="btn btn-light" id="puReset"><i class="bi bi-arrow-counterclockwise me-1"></i> {{ __('Pilih folder lain') }}</button>
                <div class="form-check ms-md-auto align-self-center">
                    <input class="form-check-input" type="checkbox" id="puOnlyIssues">
                    <label class="form-check-label small" for="puOnlyIssues">{{ __('Tampilkan yang bermasalah saja') }}</label>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm align-middle" id="puTable">
                    <thead><tr class="small text-muted text-uppercase">
                        <th>{{ __('Kode aset') }}</th><th>{{ __('Nama aset') }}</th><th class="text-center">{{ __('Foto di folder') }}</th><th class="text-center">{{ __('Akan diupload') }}</th><th>{{ __('Status') }}</th>
                    </tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</div>
</div>
@endsection

@push('scripts')
@php
    // Teks untuk JavaScript (dua bahasa). Disusun di sini karena @json multi-baris tidak didukung Blade.
    $jsText = [
        'start' => __('Upload :p1 foto'),
        'assets_ok' => __('Aset cocok'),
        'photos_go' => __('Foto akan diupload'),
        'skipped' => __('Foto dilewati'),
        'ignored' => __('File bukan foto (diabaikan)'),
        'not_found' => __('Kode tidak ditemukan'),
        'full' => __('Foto sudah penuh'),
        'disposed' => __('Aset dihapuskan'),
        'partial' => __('Sebagian'),
        'ready' => __('Siap'),
        'too_big' => __('foto lebih dari 5 MB dilewati'),
        'uploading' => __('Mengupload :p1 dari :p2 foto...'),
        'done' => __('Selesai: :p1 foto berhasil diupload ke :p2 aset.'),
        'done_fail' => __(':p1 foto gagal — lihat kolom status.'),
        'stopped' => __('Upload dihentikan. :p1 foto sudah tersimpan.'),
        'uploaded' => __('Terupload'),
        'failed' => __('Gagal'),
        'nothing' => __('Tidak ada foto yang bisa diupload. Periksa nama folder/kode aset.'),
        'no_images' => __('Tidak ditemukan file foto (JPG/PNG) di folder yang dipilih.'),
        'net_error' => __('Koneksi terputus atau server tidak merespons.'),
        'leave' => __('Upload sedang berjalan. Yakin ingin meninggalkan halaman?'),
    ];
@endphp
<script>
(function () {
    var URL_CHECK = @json(route('assets.photo-upload.check'));
    var URL_STORE = @json(route('assets.photo-upload.store'));
    var CSRF = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var MAX_BYTES = {{ (int) $maxMb }} * 1024 * 1024;
    var BATCH_FILES = 5, BATCH_BYTES = 20 * 1024 * 1024, WORKERS = 2;
    var T = @json($jsText);
    function tr(s, a, b) { return s.replace(':p1', a).replace(':p2', b); }
    function $(id) { return document.getElementById(id); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

    var groups = {};      // code -> {code, name, url, status, message, slots, files:[], queued:[], done:0, failed:0, errors:[]}
    var ignored = 0, running = false, stopped = false;

    /* ---------- Baca folder / file ---------- */
    function isImage(name) { return /\.(jpe?g|png)$/i.test(name); }
    function codeFromName(name) {
        var base = name.replace(/\.[^.]+$/, '');
        return base.replace(/(?:_\d+|\s*\(\d+\))$/, '').trim();
    }
    // Kandidat kode: nama folder terdekat, lalu nama file. Server menentukan yang benar.
    function candidates(file) {
        var parts = (file._path || file.webkitRelativePath || file.name).split('/').filter(Boolean);
        var list = [];
        if (parts.length >= 2) list.push(parts[parts.length - 2].trim());
        list.push(codeFromName(parts[parts.length - 1]));
        return list.filter(function (c, i) { return c && list.indexOf(c) === i; });
    }

    function collect(files) {
        var images = [];
        ignored = 0;
        Array.prototype.forEach.call(files, function (f) {
            if (isImage(f.name)) images.push(f);
            else if (!/^\./.test(f.name) && !/^(thumbs\.db|desktop\.ini)$/i.test(f.name)) ignored++;
        });
        if (!images.length) {
            Swal.fire({ icon: 'warning', text: T.no_images });
            return;
        }
        check(images);
    }

    // Drag & drop folder (termasuk sub-folder).
    function readEntry(entry, path, out) {
        return new Promise(function (resolve) {
            if (entry.isFile) {
                entry.file(function (f) { f._path = path + f.name; out.push(f); resolve(); }, function () { resolve(); });
            } else if (entry.isDirectory) {
                var reader = entry.createReader(), all = [];
                (function readBatch() {
                    reader.readEntries(function (ents) {
                        if (!ents.length) {
                            Promise.all(all.map(function (e) { return readEntry(e, path + entry.name + '/', out); })).then(resolve);
                        } else { all = all.concat(Array.prototype.slice.call(ents)); readBatch(); }
                    }, function () { resolve(); });
                })();
            } else resolve();
        });
    }

    var drop = $('puDrop');
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
    drop.addEventListener('drop', function (e) {
        if (running) return;
        var items = e.dataTransfer.items, out = [], jobs = [];
        if (items && items.length && items[0].webkitGetAsEntry) {
            Array.prototype.forEach.call(items, function (it) { var en = it.webkitGetAsEntry(); if (en) jobs.push(readEntry(en, '', out)); });
            Promise.all(jobs).then(function () { collect(out); });
        } else collect(e.dataTransfer.files);
    });
    $('puFolder').addEventListener('change', function () { collect(this.files); this.value = ''; });
    $('puFiles').addEventListener('change', function () { collect(this.files); this.value = ''; });

    /* ---------- Pratinjau ---------- */
    function check(images) {
        $('puDrop').classList.add('pu-hidden');
        $('puGuide').classList.add('pu-hidden');
        $('puScanning').classList.remove('pu-hidden');

        var counts = {};
        images.forEach(function (f) { f._cands = candidates(f); f._cands.forEach(function (c) { counts[c] = (counts[c] || 0) + 1; }); });
        var payload = Object.keys(counts).map(function (c) { return { code: c, files: counts[c] }; });

        fetch(URL_CHECK, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: JSON.stringify({ codes: payload }) })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (res) {
                var found = {}, rows = {};
                res.rows.forEach(function (r) { rows[r.code.toUpperCase()] = r; if (r.status !== 'not_found') found[r.code.toUpperCase()] = r; });
                groups = {};
                images.forEach(function (f) {
                    var hit = null;
                    for (var i = 0; i < f._cands.length; i++) { if (found[f._cands[i].toUpperCase()]) { hit = found[f._cands[i].toUpperCase()]; break; } }
                    var r = hit || rows[(f._cands[0] || '').toUpperCase()] || { code: f._cands[0] || f.name, status: 'not_found', message: '' };
                    var key = r.code.toUpperCase();
                    if (!groups[key]) groups[key] = { code: r.code, name: r.name, url: r.url, status: r.status, message: r.message, slots: r.slots || 0, files: [], queued: [], big: 0, done: 0, failed: 0, errors: [] };
                    groups[key].files.push(f);
                });
                Object.keys(groups).forEach(function (k) {
                    var g = groups[k];
                    if (g.status === 'not_found' || g.status === 'disposed' || g.status === 'full') return;
                    g.files.forEach(function (f) {
                        if (f.size > MAX_BYTES) { g.big++; return; }
                        if (g.queued.length < g.slots) g.queued.push(f);
                    });
                });
                render();
            })
            .catch(function () { Swal.fire({ icon: 'error', text: T.net_error }); reset(); })
            .finally(function () { $('puScanning').classList.add('pu-hidden'); });
    }

    function totals() {
        var t = { assets: 0, go: 0, skip: 0, done: 0, failed: 0, doneAssets: 0 };
        Object.keys(groups).forEach(function (k) {
            var g = groups[k];
            if (g.queued.length) t.assets++;
            t.go += g.queued.length; t.skip += g.files.length - g.queued.length;
            t.done += g.done; t.failed += g.failed; if (g.done) t.doneAssets++;
        });
        return t;
    }

    function stat(label, val, cls) { return '<div class="pu-stat"><small>' + esc(label) + '</small><b class="' + (cls || '') + '">' + val.toLocaleString('id-ID') + '</b></div>'; }

    function render() {
        var t = totals();
        $('puPreview').classList.remove('pu-hidden');
        $('puStats').innerHTML = stat(T.assets_ok, t.assets, 'text-success') + stat(T.photos_go, t.go, 'text-primary') + stat(T.skipped, t.skip, t.skip ? 'text-warning' : '') + (ignored ? stat(T.ignored, ignored, 'text-muted') : '');
        var startBtn = $('puStart');
        startBtn.querySelector('span').textContent = tr(T.start, t.go.toLocaleString('id-ID'));
        startBtn.disabled = running || t.go === 0 || t.done + t.failed > 0;

        var onlyIssues = $('puOnlyIssues').checked;
        var keys = Object.keys(groups).sort(function (a, b) {
            var rank = function (g) { return g.status === 'not_found' ? 0 : g.status === 'disposed' || g.status === 'full' ? 1 : g.status === 'partial' || g.big ? 2 : 3; };
            return rank(groups[a]) - rank(groups[b]) || a.localeCompare(b);
        });
        var html = '';
        keys.forEach(function (k) {
            var g = groups[k], chip, note = g.message || '';
            if (g.status === 'not_found') chip = '<span class="pu-chip pu-bad">' + esc(T.not_found) + '</span>';
            else if (g.status === 'disposed') chip = '<span class="pu-chip pu-bad">' + esc(T.disposed) + '</span>';
            else if (g.status === 'full') chip = '<span class="pu-chip pu-mute">' + esc(T.full) + '</span>';
            else if (g.failed) chip = '<span class="pu-chip pu-bad">' + esc(T.failed) + ' ' + g.failed + '</span>' + (g.done ? ' <span class="pu-chip pu-ok">' + esc(T.uploaded) + ' ' + g.done + '</span>' : '');
            else if (g.done) chip = '<span class="pu-chip pu-ok"><i class="bi bi-check2"></i> ' + esc(T.uploaded) + ' ' + g.done + '</span>';
            else if (g.status === 'partial' || g.big) chip = '<span class="pu-chip pu-warn">' + esc(T.partial) + '</span>';
            else chip = '<span class="pu-chip pu-ok">' + esc(T.ready) + '</span>';

            if (g.big) note = (note ? note + ' · ' : '') + g.big + ' ' + T.too_big;
            if (g.errors.length) note = (note ? note + ' · ' : '') + g.errors.slice(0, 3).join(' · ');

            var issue = g.status !== 'ok' || g.big || g.failed;
            if (onlyIssues && !issue) return;
            html += '<tr><td class="fw-semibold text-nowrap">' + esc(g.code) + '</td>'
                + '<td>' + (g.url ? '<a href="' + esc(g.url) + '" target="_blank">' + esc(g.name) + '</a>' : '<span class="text-muted">—</span>') + '</td>'
                + '<td class="text-center">' + g.files.length + '</td>'
                + '<td class="text-center fw-semibold">' + g.queued.length + '</td>'
                + '<td>' + chip + (note ? '<div class="small text-muted mt-1">' + esc(note) + '</div>' : '') + '</td></tr>';
        });
        document.querySelector('#puTable tbody').innerHTML = html;
    }
    $('puOnlyIssues').addEventListener('change', render);

    /* ---------- Upload bertahap ---------- */
    function buildBatches() {
        var queue = [];
        Object.keys(groups).forEach(function (k) { groups[k].queued.forEach(function (f) { queue.push({ g: groups[k], f: f }); }); });
        var batches = [], cur = [], size = 0;
        queue.forEach(function (item) {
            if (cur.length && (cur.length >= BATCH_FILES || size + item.f.size > BATCH_BYTES)) { batches.push(cur); cur = []; size = 0; }
            cur.push(item); size += item.f.size;
        });
        if (cur.length) batches.push(cur);
        return batches;
    }

    function send(batch, attempt) {
        var fd = new FormData();
        batch.forEach(function (it) { fd.append('photos[]', it.f, it.f.name); fd.append('codes[]', it.g.code); });
        return fetch(URL_STORE, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: fd })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, body: j }; }); })
            .catch(function () {
                if (attempt < 2) return new Promise(function (res) { setTimeout(res, 1500); }).then(function () { return send(batch, attempt + 1); });
                return { status: 0, body: {} };
            });
    }

    function start() {
        var batches = buildBatches(), total = 0, finished = 0;
        batches.forEach(function (b) { total += b.length; });
        if (!total) { Swal.fire({ icon: 'info', text: T.nothing }); return; }

        running = true; stopped = false;
        $('puStart').disabled = true; $('puReset').disabled = true;
        $('puStop').classList.remove('pu-hidden'); $('puStop').disabled = false;
        $('puProgressBox').classList.remove('pu-hidden');
        $('puDone').classList.add('pu-hidden'); $('puFatal').classList.add('pu-hidden');

        function progress() {
            var pct = Math.round(finished / total * 100);
            $('puBar').style.width = pct + '%'; $('puProgressPct').textContent = pct + '%';
            $('puProgressText').textContent = tr(T.uploading, finished.toLocaleString('id-ID'), total.toLocaleString('id-ID'));
        }
        progress();

        var next = 0;
        function worker() {
            if (stopped || next >= batches.length) return Promise.resolve();
            var batch = batches[next++];
            return send(batch, 0).then(function (res) {
                if (res.status === 422 && res.body.storage_full) {
                    stopped = true;
                    $('puFatal').textContent = res.body.message; $('puFatal').classList.remove('pu-hidden');
                    return;
                }
                if (res.status === 200 && res.body.results) {
                    res.body.results.forEach(function (r) {
                        var it = batch[r.index];
                        if (r.ok) it.g.done++; else { it.g.failed++; it.g.errors.push(it.f.name + ': ' + r.message); }
                    });
                } else {
                    var msg = (res.body && res.body.message) || T.net_error;
                    batch.forEach(function (it) { it.g.failed++; it.g.errors.push(it.f.name + ': ' + msg); });
                }
                finished += batch.length; progress(); render();
            }).then(worker);
        }

        var pool = [];
        for (var w = 0; w < WORKERS; w++) pool.push(worker());
        Promise.all(pool).then(function () {
            running = false;
            $('puStop').classList.add('pu-hidden'); $('puReset').disabled = false;
            $('puBar').classList.remove('progress-bar-animated');
            var t = totals();
            var msg = stopped && t.done + t.failed < total ? tr(T.stopped, t.done.toLocaleString('id-ID')) : tr(T.done, t.done.toLocaleString('id-ID'), t.doneAssets.toLocaleString('id-ID'));
            if (t.failed) msg += ' ' + tr(T.done_fail, t.failed.toLocaleString('id-ID'));
            $('puDone').textContent = msg; $('puDone').classList.remove('pu-hidden');
            $('puDone').className = 'alert ' + (t.failed ? 'alert-warning' : 'alert-success');
            if (t.failed) $('puOnlyIssues').checked = true;
            render();
        });
    }

    function reset() {
        if (running) return;
        groups = {}; ignored = 0;
        ['puPreview', 'puProgressBox', 'puDone', 'puFatal', 'puStop'].forEach(function (id) { $(id).classList.add('pu-hidden'); });
        $('puBar').style.width = '0%'; $('puBar').classList.add('progress-bar-animated');
        $('puOnlyIssues').checked = false;
        $('puDrop').classList.remove('pu-hidden'); $('puGuide').classList.remove('pu-hidden');
    }

    $('puStart').addEventListener('click', start);
    $('puStop').addEventListener('click', function () { stopped = true; this.disabled = true; });
    $('puReset').addEventListener('click', reset);
    window.addEventListener('beforeunload', function (e) { if (running) { e.preventDefault(); e.returnValue = T.leave; return T.leave; } });
})();
</script>
@endpush
