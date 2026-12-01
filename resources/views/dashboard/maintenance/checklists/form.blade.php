@extends('dashboard.layouts.wrapper')

@section('title', $template->exists ? __('Ubah Template Checklist') : __('Buat Template Checklist'))

@section('content')
@php
    $oldItems = old('items');
    $items = $oldItems !== null
        ? collect($oldItems)->values()
        : ($template->exists ? $template->items->map(fn ($i) => $i->only(['label', 'type', 'unit', 'min_value', 'max_value', 'required', 'help'])) : collect([['label' => '', 'type' => 'ok', 'required' => true]]));
    $selectedCats = collect(old('category_ids', $template->exists ? $template->targets->whereNull('sub_category_id')->pluck('category_id')->all() : []))->map(fn ($v) => (int) $v)->all();
    $selectedSubs = collect(old('sub_category_ids', $template->exists ? $template->targets->whereNotNull('sub_category_id')->pluck('sub_category_id')->all() : []))->map(fn ($v) => (int) $v)->all();
@endphp
<style>
    .ck-card { background:var(--bs-body-bg); border:1px solid rgba(15,27,45,.08); border-radius:16px; box-shadow:0 1px 2px rgba(15,27,45,.04), 0 8px 24px -16px rgba(15,27,45,.16); }
    .ck-item { border:1px solid rgba(15,27,45,.1); border-radius:12px; padding:10px 12px; background:var(--bs-body-bg); }
    .ck-grip { cursor:grab; color:#8592a6; font-size:1.15rem; touch-action:none; }
    .ck-ghost { background:#e8f0fd; opacity:.7; }
    .ck-num-only { display:none; }
    .ck-item[data-type="number"] .ck-num-only { display:block; }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <a href="{{ route('checklists.index') }}" class="text-muted small d-inline-flex align-items-center gap-1 mb-2"><i class="bi bi-arrow-left"></i> {{ __('Template Checklist') }}</a>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ $template->exists ? route('checklists.update', $template->id) : route('checklists.store') }}">
        @csrf
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="ck-card p-3 p-md-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">{{ __('Nama template') }} *</label>
                        <input type="text" name="name" class="form-control" maxlength="120" required value="{{ old('name', $template->name) }}" placeholder="{{ __('mis. Checklist AC Split') }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">{{ __('Keterangan') }}</label>
                        <textarea name="description" class="form-control" rows="2" maxlength="500">{{ old('description', $template->description) }}</textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">{{ __('Berlaku untuk kategori (semua subkategorinya)') }}</label>
                        <select name="category_ids[]" class="form-select js-multi" multiple>
                            @foreach($categories as $c)<option value="{{ $c->id }}" @selected(in_array($c->id, $selectedCats, true))>{{ $c->category_name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">{{ __('atau subkategori tertentu') }}</label>
                        <select name="sub_category_ids[]" class="form-select js-multi" multiple>
                            @foreach($subCategories as $s)<option value="{{ $s->id }}" @selected(in_array($s->id, $selectedSubs, true))>{{ $s->category?->category_name }} › {{ $s->sub_category_name }}</option>@endforeach
                        </select>
                        <div class="small text-muted mt-1">{{ __('Bila satu aset cocok dengan beberapa template, template subkategori yang dipakai.') }}</div>
                    </div>
                    <input type="hidden" name="is_active" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="ckActive" @checked(old('is_active', $template->is_active ?? true))>
                        <label class="form-check-label" for="ckActive">{{ __('Aktif') }}</label>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="ck-card p-3 p-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold mb-0">{{ __('Butir checklist') }}</h6>
                        <span class="small text-muted"><i class="bi bi-arrows-move me-1"></i>{{ __('Tarik untuk mengubah urutan') }}</span>
                    </div>
                    <div id="ckItems" class="d-grid gap-2">
                        @foreach($items as $i => $item)
                            @include('dashboard.maintenance.checklists._item', ['i' => $i, 'item' => $item])
                        @endforeach
                    </div>
                    <template id="ckTpl">@include('dashboard.maintenance.checklists._item', ['i' => '__I__', 'item' => ['label' => '', 'type' => 'ok', 'required' => true]])</template>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-3" id="ckAdd"><i class="bi bi-plus-lg me-1"></i>{{ __('Tambah butir') }}</button>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-3">
                    <a href="{{ route('checklists.index') }}" class="btn btn-light">{{ __('Batal') }}</a>
                    <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>{{ __('Simpan template') }}</button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<link href="{{ asset('assets/vendor/select2/select2.min.css') }}" rel="stylesheet">
<script src="{{ asset('assets/vendor/select2/select2.min.js') }}"></script>
<script src="{{ asset('assets/vendor/sortable/Sortable.min.js') }}"></script>
<script>
(function () {
    if (window.jQuery && jQuery.fn.select2) {
        jQuery('.js-multi').select2({ width: '100%', placeholder: @json(__('Pilih…')) });
    }

    var list = document.getElementById('ckItems');
    var tpl = document.getElementById('ckTpl').innerHTML;
    var counter = list.children.length + 100;

    var bind = function (row) {
        var sel = row.querySelector('.js-type');
        sel.addEventListener('change', function () { row.dataset.type = sel.value; });
        row.querySelector('.js-del').addEventListener('click', function () {
            if (list.children.length > 1) { row.remove(); }
        });
    };
    Array.prototype.forEach.call(list.children, bind);

    document.getElementById('ckAdd').addEventListener('click', function () {
        var wrap = document.createElement('div');
        wrap.innerHTML = tpl.replace(/__I__/g, counter++).trim();
        var row = wrap.firstElementChild;
        list.appendChild(row);
        bind(row);
        row.querySelector('input[type=text]').focus();
    });

    if (window.Sortable) {
        Sortable.create(list, { handle: '.ck-grip', animation: 150, ghostClass: 'ck-ghost' });
    }
})();
</script>
@endpush
