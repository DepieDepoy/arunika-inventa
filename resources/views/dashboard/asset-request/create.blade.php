@extends('dashboard.layouts.wrapper')

@section('title', __('Ajukan Permintaan Aset'))

@section('content')
<style>
    .ar-card { background:var(--bs-body-bg); border:1px solid rgba(15,27,45,.08); border-radius:16px; box-shadow:0 1px 2px rgba(15,27,45,.04), 0 8px 24px -16px rgba(15,27,45,.16); }
    .ar-help { font-size:.78rem; color:#8592a6; }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="row justify-content-center">
        <div class="col-xl-8">
            <a href="{{ route('asset-requests.index') }}" class="text-muted small d-inline-flex align-items-center gap-1 mb-2"><i class="bi bi-arrow-left"></i> {{ __('Permintaan Aset') }}</a>

            @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

            <form method="POST" action="{{ route('asset-requests.store') }}" enctype="multipart/form-data" class="ar-card p-3 p-md-4">
                @csrf
                <h4 class="fw-bold mb-1">{{ __('Ajukan Permintaan Aset') }}</h4>
                <div class="text-muted small mb-4">{{ __('Permintaan dikirim ke penyetuju. Setelah disetujui, petugas aset mencatatnya sebagai aset begitu barang diterima.') }}</div>

                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-bold">{{ __('Nama barang') }} *</label>
                        <input type="text" name="item_name" class="form-control" maxlength="255" required value="{{ old('item_name') }}" placeholder="{{ __('mis. Laptop untuk staf baru') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">{{ __('Kategori') }}</label>
                        <select name="category_id" class="form-select">
                            <option value="">—</option>
                            @foreach($categories as $c)<option value="{{ $c->id }}" @selected((string) old('category_id') === (string) $c->id)>{{ $c->category_name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">{{ __('Jumlah') }} *</label>
                        <input type="number" name="quantity" class="form-control" min="1" max="10000" required value="{{ old('quantity', 1) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">{{ __('Perkiraan harga / unit') }}</label>
                        <div class="input-group"><span class="input-group-text">Rp</span><input type="number" name="estimated_price" data-money class="form-control" min="0" step="1" value="{{ old('estimated_price') }}"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">{{ __('Dibutuhkan tanggal') }} <span class="text-danger">*</span></label>
                        <input type="date" name="needed_by" class="form-control" min="{{ today()->toDateString() }}" value="{{ old('needed_by') }}" required>
                    </div>
                    @if($branches->count() > 1)
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">{{ __('Cabang') }}</label>
                            <select name="branch_id" class="form-select" data-branch-tree>
                                @include('dashboard.partials.branch-options', ['branches' => $branches, 'selected' => old('branch_id', $defaultBranch)])
                            </select>
                        </div>
                    @endif
                    <div class="col-md-{{ $branches->count() > 1 ? 6 : 12 }}">
                        <label class="form-label small fw-bold">{{ __('Lokasi / ruangan') }}</label>
                        <input type="text" name="location" class="form-control" maxlength="255" value="{{ old('location') }}" placeholder="{{ __('mis. Ruang Meeting Lt. 2') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold">{{ __('Alasan / kebutuhan') }} *</label>
                        <textarea name="reason" class="form-control" rows="3" minlength="10" maxlength="2000" required placeholder="{{ __('Jelaskan untuk apa aset ini dibutuhkan') }}">{{ old('reason') }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold">{{ __('Lampiran (opsional)') }}</label>
                        <input type="file" name="document" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                        <div class="ar-help mt-1">{{ __('Penawaran harga / spesifikasi. PDF, JPG, atau PNG, maksimal 10 MB.') }}</div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('asset-requests.index') }}" class="btn btn-light">{{ __('Batal') }}</a>
                    <button class="btn btn-primary"><i class="bi bi-send me-1"></i>{{ __('Kirim permintaan') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
