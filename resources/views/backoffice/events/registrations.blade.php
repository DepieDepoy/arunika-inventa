@extends('backoffice.layouts.app')

@section('title', 'Pendaftar Event')

@section('content')
@include('backoffice.partials.style')
@php
    $selected = $filters['event'] ? $events->firstWhere('id', $filters['event']) : null;
    $keep = array_filter(['event' => $selected?->id, 'q' => $filters['q'], 'status' => $filters['status'], 'lead' => $filters['lead']]);
    $leads = \App\Models\EventRegistration::LEADS;
@endphp

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="cms-card p-3 p-md-4 mb-4">
        <span class="cms-badge"><i class="bi bi-person-lines-fill"></i> Marketing</span>
        <h4 class="mb-1 mt-2">Pendaftar event</h4>
        <div class="text-muted small">Data dari form booth <a href="{{ route('event.show') }}" target="_blank">/event</a>. Total {{ number_format($total, 0, ',', '.') }} pendaftar dari semua event.</div>

        <div class="d-flex gap-2 flex-wrap mt-3">
            <a href="{{ route('backoffice.events.registrations', array_filter(['q' => $filters['q']])) }}" class="cms-chip {{ !$selected ? 'cms-chip-blue' : '' }}" style="font-size:.78rem;padding:6px 12px">Semua event · {{ number_format($total, 0, ',', '.') }}</a>
            @foreach($events as $ev)
                <a href="{{ route('backoffice.events.registrations', array_filter(['event' => $ev->id, 'q' => $filters['q']])) }}" class="cms-chip {{ $selected?->id === $ev->id ? 'cms-chip-blue' : '' }}" style="font-size:.78rem;padding:6px 12px">
                    @if($ev->is_open)<i class="bi bi-broadcast text-success"></i>@endif {{ $ev->title }} · {{ number_format($ev->registrations_count, 0, ',', '.') }}
                </a>
            @endforeach
        </div>

        <form method="GET" class="d-flex gap-2 flex-wrap mt-3">
            @if($selected)<input type="hidden" name="event" value="{{ $selected->id }}">@endif
            <select name="status" class="form-select" style="max-width:150px" onchange="this.form.submit()">
                <option value="">Semua status</option>
                <option value="hadir" @selected($filters['status'] === 'hadir')>Sudah hadir</option>
                <option value="belum" @selected($filters['status'] === 'belum')>Belum hadir</option>
            </select>
            <select name="lead" class="form-select" style="max-width:140px" onchange="this.form.submit()">
                <option value="">Semua lead</option>
                @foreach($leads as $k => $l)<option value="{{ $k }}" @selected($filters['lead'] === $k)>{{ $l['icon'] }} {{ $l['label'] }}</option>@endforeach
            </select>
            <div class="input-group" style="max-width:420px">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Cari email, nama, perusahaan, kode tiket, catatan…">
            </div>
            <button class="btn btn-primary">Cari</button>
            @if($filters['q'] !== '' || $filters['status'] || $filters['lead'])<a href="{{ route('backoffice.events.registrations', array_filter(['event' => $selected?->id])) }}" class="btn btn-outline-secondary">Reset</a>@endif
            <a href="{{ route('backoffice.events.export', $keep) }}" class="btn btn-outline-success ms-md-auto"><i class="bi bi-file-earmark-excel me-1"></i> Export Excel</a>
        </form>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif

    <div class="cms-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr class="small text-muted text-uppercase"><th>Waktu daftar</th><th>Nama &amp; jabatan</th><th>Perusahaan &amp; alamat</th><th>Kontak</th><th>Kehadiran &amp; lead</th>@if(!$selected)<th>Event</th>@endif<th></th></tr></thead>
                <tbody>
                    @forelse($registrations as $r)
                        <tr>
                            <td class="small text-nowrap">{{ $r->created_at?->locale('id')->translatedFormat('d M Y H:i') }}<br><span class="text-muted">{{ $r->created_at?->locale('id')->diffForHumans() }}</span></td>
                            <td class="small"><b class="text-dark">{{ $r->name }}</b><br>{{ $r->position }}</td>
                            <td class="small" style="max-width:300px"><b class="text-dark">{{ $r->company_name }}</b><br><span class="text-muted">{{ $r->address }}</span></td>
                            <td class="small text-nowrap">
                                <a href="{{ route('backoffice.events.registrations', ['q' => $r->email]) }}" title="Lihat semua event yang diikuti email ini">{{ $r->email }}</a>
                                @if(($eventsPerEmail[$r->email] ?? 1) > 1)
                                    <a href="{{ route('backoffice.events.registrations', ['q' => $r->email]) }}" class="cms-chip cms-chip-blue text-decoration-none ms-1" title="Email ini terdaftar di beberapa event">ikut {{ $eventsPerEmail[$r->email] }} event</a>
                                @endif
                                <a href="mailto:{{ $r->email }}" class="ms-1 text-muted" title="Kirim email"><i class="bi bi-envelope"></i></a><br>
                                @php $wa = preg_replace('/\D+/', '', (string) $r->phone); $wa = str_starts_with($wa, '0') ? '62' . substr($wa, 1) : $wa; @endphp
                                <a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" title="Chat WhatsApp">{{ $r->phone }} <i class="bi bi-whatsapp text-success"></i></a>
                            </td>
                            <td class="small" style="max-width:240px">
                                <span class="text-muted">{{ $r->ticket_code }}</span><br>
                                @if($r->checked_in_at)
                                    <span class="cms-chip" style="background:#dcfce7;color:#166534"><i class="bi bi-patch-check-fill"></i> Hadir {{ $r->checked_in_at->format('d/m H:i') }}</span>
                                    @if($r->checkedInBy)<span class="text-muted d-block">oleh {{ $r->checkedInBy->name }}</span>@endif
                                @else
                                    <span class="cms-chip">Belum hadir</span>
                                @endif
                                @if($r->lead_status)
                                    <div class="mt-1"><b style="color:{{ $leads[$r->lead_status]['color'] }}">{{ $leads[$r->lead_status]['icon'] }} {{ $leads[$r->lead_status]['label'] }}</b></div>
                                @endif
                                @if($r->draw)<div class="mt-1"><i class="bi bi-trophy-fill" style="color:#f59e0b"></i> {{ $r->draw->prize }}@if($r->draw->status === 'void') <span class="text-muted">(hangus)</span>@endif</div>@endif
                                @if($r->sales_note)<div class="text-muted" style="white-space:pre-line">{{ \Illuminate\Support\Str::limit($r->sales_note, 160) }}</div>@endif
                            </td>
                            @if(!$selected)<td class="small"><span class="cms-chip">{{ $r->event?->title }}</span></td>@endif
                            <td class="text-end">
                                <form method="POST" action="{{ route('backoffice.events.registrations.destroy', $r->id) }}" class="m-0 js-del" data-name="{{ $r->name }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-secondary" title="Hapus (mis. data uji / ganda)"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-5">{{ $filters['q'] !== '' ? 'Tidak ada pendaftar yang cocok dengan pencarian.' : 'Belum ada pendaftar.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($registrations->hasPages())<div class="p-3">{{ $registrations->links() }}</div>@endif
    </div>
</div>
@endsection

@section('js')
<script>
document.querySelectorAll('.js-del').forEach(function (f) {
    f.addEventListener('submit', function (e) {
        if (f.dataset.ok) return;
        e.preventDefault();
        Swal.fire({ icon: 'warning', title: 'Hapus pendaftar?', text: 'Data "' + f.dataset.name + '" akan dihapus permanen.', showCancelButton: true, confirmButtonText: 'Hapus', cancelButtonText: 'Batal', confirmButtonColor: '#dc2626', reverseButtons: true })
            .then(function (r) { if (r.isConfirmed) { f.dataset.ok = 1; f.submit(); } });
    });
});
</script>
@endsection
