{{-- Form event (baru / edit). Variabel: $action, $ev (Event|null), $submit --}}
@php
    // Nilai lama hanya dipakai untuk form yang barusan dikirim (bukan semua form edit di halaman).
    $mine = (string) old('_event_id') === (string) ($ev?->id ?? '');
    $val = fn ($key, $fallback) => $mine ? old($key, $fallback) : $fallback;
@endphp
<form method="POST" action="{{ $action }}">
    @csrf
    <input type="hidden" name="_event_id" value="{{ $ev?->id }}">
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label fw-semibold small">Judul event <span class="text-danger">*</span></label>
            <input type="text" name="title" class="form-control" maxlength="150" required placeholder="HR Expo 2026" value="{{ $val('title', $ev?->title) }}">
            <div class="cms-help">Tampil sebagai judul besar di /event dan menjadi kategori pendaftar.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold small">Lokasi</label>
            <input type="text" name="venue" class="form-control" maxlength="200" placeholder="JICC Senayan, Hall A" value="{{ $val('venue', $ev?->venue) }}">
        </div>
        <div class="col-md-4">
            <label class="form-label fw-semibold small">Booth</label>
            <input type="text" name="booth" class="form-control" maxlength="100" placeholder="A17" value="{{ $val('booth', $ev?->booth) }}">
        </div>
        <div class="col-md-4">
            <label class="form-label fw-semibold small">Tanggal mulai <span class="text-danger">*</span></label>
            <input type="date" name="starts_on" class="form-control" required value="{{ $val('starts_on', $ev?->starts_on?->format('Y-m-d')) }}">
        </div>
        <div class="col-md-4">
            <label class="form-label fw-semibold small">Tanggal selesai <span class="text-danger">*</span></label>
            <input type="date" name="ends_on" class="form-control" required value="{{ $val('ends_on', $ev?->ends_on?->format('Y-m-d')) }}">
        </div>
    </div>
    <div class="mt-3"><button class="btn btn-primary"><i class="bi bi-check2 me-1"></i> {{ $submit }}</button></div>
</form>
