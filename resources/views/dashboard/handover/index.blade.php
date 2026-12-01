@extends('dashboard.layouts.wrapper')

@section('title', __('Berita Acara Serah Terima'))

@section('content')
<style>
    .bs-card { background:var(--bs-body-bg); border:1px solid rgba(15,27,45,.08); border-radius:16px; box-shadow:0 1px 2px rgba(15,27,45,.04), 0 8px 24px -16px rgba(15,27,45,.16); }
    .bs-tabs { display:flex; flex-wrap:wrap; gap:6px; }
    .bs-tabs a { font-size:.8rem; font-weight:700; padding:6px 12px; border-radius:999px; background:var(--bs-tertiary-bg, #f4f7fb); color:inherit; text-decoration:none; border:1px solid transparent; }
    .bs-tabs a.on { border-color:#1f5fbf; color:#1f5fbf; background:#e8f0fd; }
    .bs-item { border-top:1px solid rgba(15,27,45,.08); padding:16px 18px; }
    .bs-item:first-child { border-top:0; }
    .bs-item.mine-pending { background:linear-gradient(90deg, rgba(245,158,11,.08), transparent 40%); }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="bs-card p-3 p-md-4 mb-4">
        <h4 class="mb-1 fw-bold"><i class="bi bi-file-earmark-check me-1 text-primary"></i>{{ __('Berita Acara Serah Terima') }}</h4>
        <div class="text-muted small">{{ __('BAST dibuat otomatis saat aset diserahkan, dialihkan, dikembalikan, atau dimutasi antar-cabang. Penerima mengonfirmasi lewat tombol "Saya terima" (pengganti tanda tangan); dokumen bisa dicetak / disimpan PDF.') }}</div>
        <div class="d-flex flex-wrap justify-content-between gap-2 mt-3">
            <div class="bs-tabs">
                <a href="{{ route('handovers.index') }}" class="{{ $tab === 'mine' ? 'on' : '' }}">{{ __('BAST saya') }}@if($pendingMine) · <span class="text-warning">{{ __(':p1 perlu konfirmasi', ['p1' => $pendingMine]) }}</span>@endif</a>
                @if($canAll)<a href="{{ route('handovers.index', ['tab' => 'all']) }}" class="{{ $tab === 'all' ? 'on' : '' }}">{{ __('Semua BAST') }}</a>@endif
            </div>
            <form method="GET" class="d-flex gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="{{ __('Cari nomor, nama, atau kode aset') }}">
            </form>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="bs-card">
        @forelse($documents as $d)
            @php $mustConfirm = $d->isPending() && (int) $d->second_party_id === (int) auth()->id(); @endphp
            <div class="bs-item {{ $mustConfirm ? 'mine-pending' : '' }}">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <div>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <b>{{ $d->document_no }}</b>
                            <span class="badge bg-light text-dark">{{ $d->typeLabel() }}</span>
                            @if($d->isPending())
                                <span class="badge bg-warning-subtle text-warning">{{ __('Menunggu konfirmasi penerima') }}</span>
                            @else
                                <span class="badge bg-success-subtle text-success">{{ __('Dikonfirmasi') }}</span>
                            @endif
                        </div>
                        <div class="small text-muted mt-1">
                            {{ $d->entity_name }}@if($d->branch_name) · {{ $d->branch_name }}@endif · {{ $d->handed_at->translatedFormat('d M Y') }}
                        </div>
                        <div class="mt-1">
                            <span class="text-muted small">{{ __('Pihak I') }}:</span> {{ $d->first_party_name ?? '—' }}
                            <i class="bi bi-arrow-right mx-1 text-muted"></i>
                            <span class="text-muted small">{{ __('Pihak II') }}:</span> {{ $d->second_party_name ?? '—' }}
                        </div>
                        <div class="small mt-1">
                            @foreach(array_slice($d->items, 0, 3) as $item)
                                <span class="badge bg-primary-subtle text-primary me-1">{{ $item['code'] }} · {{ $item['name'] }}</span>
                            @endforeach
                            @if(count($d->items) > 3)<span class="text-muted">{{ __('+:p1 aset lainnya', ['p1' => count($d->items) - 3]) }}</span>@endif
                        </div>
                    </div>
                    <div class="d-flex gap-2 align-items-start">
                        <a href="{{ route('handovers.print', $d->id) }}" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-printer me-1"></i>{{ __('Lihat / cetak') }}</a>
                        @if($mustConfirm)
                            <button class="btn btn-sm btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#bsConfirm{{ $d->id }}"><i class="bi bi-check2-circle me-1"></i>{{ __('Saya terima') }}</button>
                        @endif
                    </div>
                </div>
                @if($mustConfirm)
                    <div class="collapse mt-2" id="bsConfirm{{ $d->id }}">
                        <form method="POST" action="{{ route('handovers.confirm', $d->id) }}" class="row g-2 p-3 rounded-3" style="background:var(--bs-tertiary-bg, #f4f7fb)">
                            @csrf
                            <div class="col-12 small">{{ __('Dengan mengonfirmasi, Anda menyatakan sudah menerima aset di atas dalam kondisi sesuai berita acara dan bertanggung jawab atas penggunaannya.') }}</div>
                            <div class="col-md-9"><input type="text" name="confirm_note" maxlength="500" class="form-control form-control-sm" placeholder="{{ __('Catatan kondisi (opsional), mis. "ada goresan kecil di sisi kiri"') }}"></div>
                            <div class="col-md-3 d-grid"><button class="btn btn-sm btn-success">{{ __('Konfirmasi penerimaan') }}</button></div>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <div class="text-center text-muted py-5"><i class="bi bi-file-earmark fs-3 d-block mb-1"></i>{{ __('Belum ada berita acara.') }}</div>
        @endforelse
    </div>
    <div class="mt-3">{{ $documents->links() }}</div>
</div>
@endsection
