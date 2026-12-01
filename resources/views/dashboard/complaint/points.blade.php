@extends('dashboard.layouts.wrapper')

@section('title', __('Titik QR Keluhan'))

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between gap-2 align-items-center">
            <div>
                <h5 class="mb-0"><i class="bi bi-qr-code me-1 text-primary"></i>{{ __('Titik QR Keluhan') }}</h5>
                <small class="text-muted">{{ __('Satu QR per tempat (mis. Lobby, Toilet Lt.2, Gudang). Laporan dari QR ini masuk ke cabang & PT pemiliknya.') }}</small>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('complaints.index') }}" class="btn btn-outline-secondary"><i class="bi bi-megaphone me-1"></i>{{ __('Daftar laporan') }}</a>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalPoint"><i class="fa-solid fa-plus"></i> {{ __('Buat QR') }}</button>
            </div>
        </div>
        <div class="card-body">
            @if(session('success'))<div class="alert alert-success">{{ session('success') }}
                @if(session('created_point'))<a class="ms-2 fw-bold" target="_blank" href="{{ route('complaints.points.print', session('created_point')) }}"><i class="bi bi-printer"></i> {{ __('Cetak sekarang') }}</a>@endif
            </div>@endif
            @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('Titik QR') }}</th>
                            <th>{{ __('PT / Cabang') }}</th>
                            <th class="text-center">{{ __('Laporan') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="text-center">{{ __('Aksi') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($points as $p)
                            <tr>
                                <td>
                                    <div class="fw-bold">{{ $p->name }}</div>
                                    @if($p->location)<small class="text-muted"><i class="bi bi-geo-alt"></i> {{ $p->location->name }}</small>@endif
                                </td>
                                <td>
                                    <div>{{ $p->branch?->branch_name }}</div>
                                    <small class="text-muted">{{ $p->branch?->entityName() }}</small>
                                </td>
                                <td class="text-center">
                                    {{ $p->complaints_count }}
                                    @if($p->open_count)<span class="badge bg-warning text-dark ms-1">{{ __(':p1 terbuka', ['p1' => $p->open_count]) }}</span>@endif
                                </td>
                                <td>
                                    @if($p->is_active)<span class="badge bg-success-subtle text-success">{{ __('Aktif') }}</span>@else<span class="badge bg-secondary-subtle text-secondary">{{ __('Nonaktif') }}</span>@endif
                                </td>
                                <td class="text-center text-nowrap">
                                    <a class="btn btn-sm btn-outline-primary" target="_blank" href="{{ route('complaints.points.print', $p->id) }}"><i class="bi bi-printer"></i> {{ __('Cetak') }}</a>
                                    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ $p->publicUrl() }}" title="{{ __('Buka halaman publik') }}"><i class="bi bi-box-arrow-up-right"></i></a>
                                    <form method="POST" action="{{ route('complaints.points.toggle', $p->id) }}" class="d-inline">@csrf
                                        <button class="btn btn-sm {{ $p->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">{{ $p->is_active ? __('Nonaktifkan') : __('Aktifkan') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">{{ __('Belum ada titik QR. Klik "Buat QR" untuk mulai.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalPoint" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('complaints.points.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">{{ __('Buat QR keluhan') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">{{ __('PT & cabang') }} <span class="text-danger">*</span></label>
                    <select name="branch_id" id="kpBranch" class="form-select" required data-branch-tree>
                        @include('dashboard.partials.branch-options', ['branches' => $branches, 'selected' => old('branch_id')])
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Lokasi (opsional)') }}</label>
                    <select name="location_id" id="kpLocation" class="form-select">
                        <option value="">{{ __('— Seluruh cabang —') }}</option>
                        @foreach($locations as $l)
                            <option value="{{ $l->id }}" data-branch="{{ $l->branch_id }}" @selected(old('location_id') == $l->id)>{{ $l->name }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted">{{ __('Lokasi diambil dari master Lokasi cabang tersebut.') }}</small>
                </div>
                <div class="mb-1">
                    <label class="form-label">{{ __('Nama titik QR') }} <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="kpName" class="form-control" maxlength="150" required value="{{ old('name') }}" placeholder="{{ __('Contoh: Toilet Lt.2 / Lobby / Area Parkir') }}">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Tutup') }}</button>
                <button class="btn btn-primary">{{ __('Buat QR') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('js')
<script>
(function () {
    const branch = document.getElementById('kpBranch');
    const loc = document.getElementById('kpLocation');
    const name = document.getElementById('kpName');

    // Lokasi mengikuti cabang terpilih.
    function filterLocations() {
        Array.from(loc.options).forEach(o => {
            if (!o.value) return;
            const show = o.dataset.branch === branch.value;
            o.hidden = !show;
            o.disabled = !show;
        });
        if (loc.selectedOptions[0]?.disabled) loc.value = '';
    }
    branch.addEventListener('change', filterLocations);
    filterLocations();

    // Nama otomatis dari lokasi bila masih kosong.
    loc.addEventListener('change', () => {
        if (!name.value.trim() && loc.value) name.value = loc.selectedOptions[0].text;
    });

    @if($errors->any())
        new bootstrap.Modal(document.getElementById('modalPoint')).show();
    @endif
})();
</script>
@endsection
