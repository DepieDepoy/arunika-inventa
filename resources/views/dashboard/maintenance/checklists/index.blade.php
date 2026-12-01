@extends('dashboard.layouts.wrapper')

@section('title', __('Template Checklist'))

@section('content')
@php
    $starterIcons = ['ac' => 'bi-snow', 'vehicle' => 'bi-car-front', 'genset' => 'bi-lightning-charge', 'apar' => 'bi-fire', 'computer' => 'bi-laptop', 'lamp' => 'bi-lightbulb'];
@endphp
<style>
    .ck-card { background:var(--bs-body-bg); border:1px solid rgba(15,27,45,.08); border-radius:16px; box-shadow:0 1px 2px rgba(15,27,45,.04), 0 8px 24px -16px rgba(15,27,45,.16); }
    .ck-row { border-top:1px solid rgba(15,27,45,.08); padding:14px 18px; }
    .ck-row:first-child { border-top:0; }
    .ck-tag { font-size:.72rem; padding:2px 9px; border-radius:999px; background:#e8f0fd; color:#1f5fbf; font-weight:700; }
    .ck-starters { display:grid; grid-template-columns:repeat(auto-fill, minmax(min(100%, 220px), 1fr)); gap:10px; }
    .ck-starter { border:1px dashed rgba(15,27,45,.18); border-radius:12px; padding:12px; }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="ck-card p-3 p-md-4 mb-4 d-flex flex-wrap justify-content-between gap-2 align-items-start">
        <div>
            <h4 class="mb-1 fw-bold"><i class="bi bi-ui-checks me-1 text-primary"></i>{{ __('Template Checklist') }}</h4>
            <div class="text-muted small">{{ __('Checklist dipasang per kategori / subkategori aset. Semua teknisi mengisi butir yang sama saat menyelesaikan maintenance aset tersebut.') }}</div>
        </div>
        <a href="{{ route('checklists.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('Buat template') }}</a>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="ck-card mb-4">
        @forelse($templates as $t)
            <div class="ck-row d-flex flex-wrap justify-content-between gap-2 align-items-start {{ $t->is_active ? '' : 'opacity-50' }}">
                <div>
                    <div class="fw-bold">{{ $t->name }} @unless($t->is_active)<span class="badge bg-secondary ms-1">{{ __('Nonaktif') }}</span>@endunless</div>
                    <div class="small text-muted">{{ __(':p1 butir · dipakai :p2 kali', ['p1' => $t->items_count, 'p2' => $t->results_count]) }}</div>
                    <div class="d-flex flex-wrap gap-1 mt-1">
                        @forelse($t->targets as $target)
                            <span class="ck-tag">{{ $target->subCategory ? $target->category?->category_name . ' › ' . $target->subCategory->sub_category_name : $target->category?->category_name . ' (' . __('semua') . ')' }}</span>
                        @empty
                            <span class="small text-warning"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Belum dipasang ke kategori, jadi belum dipakai.') }}</span>
                        @endforelse
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('checklists.edit', $t->id) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil-square"></i></a>
                    <form method="POST" action="{{ route('checklists.destroy', $t->id) }}" onsubmit="return confirm(@js(__('Hapus template ini? Bila sudah pernah dipakai, template hanya dinonaktifkan.')))">
                        @csrf @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                    </form>
                </div>
            </div>
        @empty
            <div class="p-4 text-center text-muted">{{ __('Belum ada template. Mulai dari contoh di bawah atau buat sendiri.') }}</div>
        @endforelse
    </div>

    <div class="ck-card p-3 p-md-4">
        <h6 class="fw-bold mb-1">{{ __('Contoh siap pakai') }}</h6>
        <div class="small text-muted mb-3">{{ __('Pasang, lalu sesuaikan butirnya dan pilih kategori asetnya.') }}</div>
        <div class="ck-starters">
            @foreach($starters as $key => [$name, $description, $items])
                <form method="POST" action="{{ route('checklists.starter') }}" class="ck-starter">
                    @csrf
                    <input type="hidden" name="starter" value="{{ $key }}">
                    <div class="fw-semibold"><i class="bi {{ $starterIcons[$key] ?? 'bi-ui-checks' }} me-1 text-primary"></i>{{ __($name) }}</div>
                    <div class="small text-muted mb-2">{{ __(':p1 butir', ['p1' => count($items)]) }}</div>
                    <button class="btn btn-sm btn-outline-primary">{{ __('Pasang') }}</button>
                </form>
            @endforeach
        </div>
    </div>
</div>
@endsection
