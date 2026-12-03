@extends('backoffice.layouts.app')

@section('title', 'Event')

@section('content')
@include('backoffice.partials.style')
@php
    $publicUrl = route('event.show');
    $open = $events->firstWhere('is_open', true);
@endphp
<style>
    .ev-row { border:1px solid rgba(15,27,45,.08); border-radius:16px; padding:18px 20px; background:var(--bs-body-bg); }
    .ev-row + .ev-row { margin-top:12px; }
    .ev-row.is-open { border-color:#10b981; box-shadow:0 0 0 3px rgba(16,185,129,.12); }
    .ev-title { font-size:1.05rem; font-weight:800; color:#0b2447; }
    .ev-meta { display:flex; flex-wrap:wrap; gap:6px 16px; font-size:.84rem; color:#5b6b82; margin-top:4px; }
    .ev-count { min-width:92px; text-align:center; padding:8px 12px; border-radius:12px; background:#f1f5fb; }
    .ev-count b { display:block; font-size:1.4rem; line-height:1.1; color:#0b2447; }
    .ev-count small { font-size:.7rem; color:#8592a6; font-weight:700; text-transform:uppercase; letter-spacing:.06em; }
    .chip-open { background:#dcfce7; color:#166534; }
    .chip-closed { background:#eef2f7; color:#4b5a6e; }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="cms-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between gap-3 align-items-start">
            <div>
                <span class="cms-badge"><i class="bi bi-calendar2-week"></i> Marketing</span>
                <h4 class="mb-1 mt-2">Event &amp; form pendaftaran booth</h4>
                <div class="text-muted small" style="max-width:640px">
                    Pengunjung scan <b>poster QR</b> lalu mengisi form di HP sendiri (<a href="{{ $publicUrl }}" target="_blank">{{ $publicUrl }}</a>) dan mendapat
                    <b>tiket QR</b> (juga dikirim ke email). Tim memindai tiket di menu <a href="{{ route('backoffice.events.checkin') }}">Check-in booth</a>.
                    Untuk laptop/tablet di booth, buka <a href="{{ $publicUrl }}?mode=booth" target="_blank">/event?mode=booth</a> (form kembali kosong setelah berhasil).
                    Judul event otomatis diambil dari event yang <b>dibuka</b> di bawah — hanya satu event yang bisa dibuka sekaligus.
                    Bila tidak ada yang dibuka, halaman itu menampilkan "belum tersedia". Satu email hanya bisa mendaftar sekali per event.
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="copyLink" data-url="{{ $publicUrl }}"><i class="bi bi-link-45deg me-1"></i> Salin link</button>
                <a href="{{ $publicUrl }}" target="_blank" class="btn btn-outline-primary btn-sm"><i class="bi bi-box-arrow-up-right me-1"></i> Buka /event</a>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#newEvent"><i class="bi bi-plus-lg me-1"></i> Event baru</button>
            </div>
        </div>

        <div class="mt-3 small">
            @if($open)
                <span class="cms-chip chip-open" style="font-size:.78rem;padding:6px 12px"><i class="bi bi-broadcast me-1"></i> Sedang dibuka: {{ $open->title }}</span>
            @else
                <span class="cms-chip chip-closed" style="font-size:.78rem;padding:6px 12px"><i class="bi bi-pause-circle me-1"></i> Tidak ada event yang dibuka — /event menampilkan halaman "belum tersedia"</span>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    {{-- Form event baru --}}
    <div class="collapse {{ $errors->hasAny(['title', 'venue', 'booth', 'starts_on', 'ends_on']) && !old('_event_id') ? 'show' : '' }} {{ $events->isEmpty() ? 'show' : '' }}" id="newEvent">
        <div class="cms-card p-3 p-md-4 mb-4">
            <h6 class="mb-3"><i class="bi bi-plus-circle me-1"></i> Event baru</h6>
            @include('backoffice.events._form', ['action' => route('backoffice.events.store'), 'ev' => null, 'submit' => 'Simpan event'])
        </div>
    </div>

    @forelse($events as $ev)
        <div class="ev-row {{ $ev->is_open ? 'is-open' : '' }}">
            <div class="d-flex flex-wrap gap-3 align-items-center">
                <div class="flex-grow-1" style="min-width:240px">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="ev-title">{{ $ev->title }}</span>
                        <span class="cms-chip {{ $ev->is_open ? 'chip-open' : 'chip-closed' }}">{{ $ev->is_open ? 'Pendaftaran dibuka' : 'Ditutup' }}</span>
                        @if($ev->ends_on && $ev->ends_on->lt(today()))<span class="cms-chip">Sudah lewat</span>@endif
                    </div>
                    <div class="ev-meta">
                        @if($ev->dateLabel())<span><i class="bi bi-calendar-event me-1"></i>{{ $ev->dateLabel() }}</span>@endif
                        @if($ev->venue)<span><i class="bi bi-geo-alt me-1"></i>{{ $ev->venue }}</span>@endif
                        @if($ev->booth)<span><i class="bi bi-shop me-1"></i>Booth {{ $ev->booth }}</span>@endif
                    </div>
                </div>
                <a class="ev-count text-decoration-none" href="{{ route('backoffice.events.registrations', ['event' => $ev->id]) }}" title="Lihat pendaftar">
                    <b>{{ number_format($ev->registrations_count, 0, ',', '.') }}</b><small>Pendaftar</small>
                </a>
                <div class="d-flex gap-2 flex-wrap">
                    <form method="POST" action="{{ route('backoffice.events.toggle', $ev->id) }}" class="m-0 js-toggle" data-open="{{ $ev->is_open ? 1 : 0 }}" data-title="{{ $ev->title }}" data-other="{{ $open && $open->id !== $ev->id ? $open->title : '' }}">
                        @csrf
                        @if($ev->is_open)
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-stop-circle me-1"></i> Tutup pendaftaran</button>
                        @else
                            <button class="btn btn-sm btn-success"><i class="bi bi-play-circle me-1"></i> Buka pendaftaran</button>
                        @endif
                    </form>
                    <a href="{{ route('backoffice.events.checkin', ['event' => $ev->id]) }}" class="btn btn-sm btn-primary"><i class="bi bi-qr-code-scan me-1"></i> Check-in</a>
                    <a href="{{ route('backoffice.events.poster', $ev->id) }}" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-printer me-1"></i> Poster QR</a>
                    <a href="{{ route('backoffice.events.draw', ['event' => $ev->id]) }}" target="_blank" class="btn btn-sm btn-outline-warning"><i class="bi bi-trophy me-1"></i> Undian</a>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#edit-{{ $ev->id }}"><i class="bi bi-pencil"></i> Edit</button>
                    @if($ev->registrations_count === 0)
                        <form method="POST" action="{{ route('backoffice.events.destroy', $ev->id) }}" class="m-0 js-delete" data-title="{{ $ev->title }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary" title="Hapus event"><i class="bi bi-trash"></i></button>
                        </form>
                    @endif
                </div>
            </div>
            <div class="collapse {{ (int) old('_event_id') === $ev->id ? 'show' : '' }}" id="edit-{{ $ev->id }}">
                <hr>
                @include('backoffice.events._form', ['action' => route('backoffice.events.update', $ev->id), 'ev' => $ev, 'submit' => 'Simpan perubahan'])
            </div>
        </div>
    @empty
        <div class="cms-card p-5 text-center text-muted">
            <i class="bi bi-calendar2-plus" style="font-size:2rem"></i>
            <div class="mt-2">Belum ada event. Buat event pertama di atas, mis. <b>HR Expo 2026</b>.</div>
        </div>
    @endforelse
</div>
@endsection

@section('js')
<script>
document.getElementById('copyLink')?.addEventListener('click', function () {
    var b = this;
    navigator.clipboard.writeText(b.dataset.url).then(function () {
        b.innerHTML = '<i class="bi bi-check2 me-1"></i> Tersalin';
        setTimeout(function () { b.innerHTML = '<i class="bi bi-link-45deg me-1"></i> Salin link'; }, 1800);
    });
});
function confirmForm(selector, build) {
    document.querySelectorAll(selector).forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (f.dataset.ok) return;
            e.preventDefault();
            Swal.fire(Object.assign({ showCancelButton: true, cancelButtonText: 'Batal', reverseButtons: true }, build(f)))
                .then(function (r) { if (r.isConfirmed) { f.dataset.ok = 1; f.submit(); } });
        });
    });
}
confirmForm('.js-toggle', function (f) {
    if (f.dataset.open === '1') {
        return { icon: 'warning', title: 'Tutup pendaftaran?', text: '"' + f.dataset.title + '" tidak bisa diisi lagi. /event akan menampilkan halaman belum tersedia.', confirmButtonText: 'Ya, tutup', confirmButtonColor: '#dc2626' };
    }
    return { icon: 'question', title: 'Buka pendaftaran?', text: '"' + f.dataset.title + '" akan tampil di /event.' + (f.dataset.other ? ' Event "' + f.dataset.other + '" otomatis ditutup.' : ''), confirmButtonText: 'Ya, buka', confirmButtonColor: '#10b981' };
});
confirmForm('.js-delete', function (f) {
    return { icon: 'warning', title: 'Hapus event?', text: '"' + f.dataset.title + '" akan dihapus.', confirmButtonText: 'Hapus', confirmButtonColor: '#dc2626' };
});
</script>
@endsection
