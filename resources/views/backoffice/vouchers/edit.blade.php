@extends('backoffice.layouts.app')

@section('title', 'Ubah voucher')

@section('content')
@include('backoffice.partials.style')

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="cms-card p-3 p-md-4 mb-4">
        <a href="{{ route('backoffice.vouchers.index') }}" class="small text-decoration-none"><i class="bi bi-arrow-left me-1"></i> Daftar voucher</a>
        <h4 class="mb-1 mt-2">Ubah voucher {{ $voucher->code }}</h4>
        <div class="text-muted small">Perubahan berlaku untuk transaksi berikutnya. Transaksi yang sudah dibuat tidak ikut berubah.</div>
    </div>

    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="cms-card p-3 p-md-4">
        @include('backoffice.vouchers._form', ['action' => route('backoffice.vouchers.update', $voucher), 'v' => $voucher, 'submit' => 'Simpan perubahan'])
    </div>
</div>
@endsection
