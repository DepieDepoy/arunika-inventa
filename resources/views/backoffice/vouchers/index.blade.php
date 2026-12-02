@extends('backoffice.layouts.app')

@section('title', 'Voucher')

@section('content')
@include('backoffice.partials.style')
@php
    $rp = fn ($v) => 'Rp' . number_format((float) $v, 0, ',', '.');
    $planNames = $plans->pluck('plan_name', 'id');
@endphp

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="cms-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between gap-3 align-items-start">
            <div>
                <span class="cms-badge"><i class="bi bi-ticket-perforated"></i> Bisnis</span>
                <h4 class="mb-1 mt-2">Voucher</h4>
                <div class="text-muted small" style="max-width:680px">
                    Kode potongan persentase atau nominal. Pelanggan memasukkan kode di halaman <b>Langganan</b> sebelum membayar;
                    potongan dihitung dari harga sebelum pajak, lalu {{ \App\Services\Billing\TaxSettings::rate() > 0 ? \App\Services\Billing\TaxSettings::label() : 'pajak' }} dihitung dari harga setelah potongan.
                    Kolom voucher hanya muncul di halaman pelanggan bila ada minimal satu voucher aktif.
                </div>
            </div>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#newVoucher"><i class="bi bi-plus-lg me-1"></i> Voucher baru</button>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="collapse {{ $errors->any() || $vouchers->isEmpty() ? 'show' : '' }}" id="newVoucher">
        <div class="cms-card p-3 p-md-4 mb-4">
            <h6 class="mb-3"><i class="bi bi-plus-circle me-1"></i> Voucher baru</h6>
            @include('backoffice.vouchers._form', ['action' => route('backoffice.vouchers.store'), 'v' => null, 'submit' => 'Simpan voucher'])
        </div>
    </div>

    <div class="cms-card p-0">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small text-muted">
                        <th class="ps-3">Kode</th>
                        <th>Potongan</th>
                        <th>Syarat</th>
                        <th>Periode</th>
                        <th class="text-center">Dipakai</th>
                        <th>Status</th>
                        <th class="text-end pe-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($vouchers as $v)
                        @php [$st, $color] = $v->statusLabel(); @endphp
                        <tr>
                            <td class="ps-3">
                                <code class="fw-bold fs-6">{{ $v->code }}</code>
                                <div class="small text-muted">{{ $v->name }}</div>
                            </td>
                            <td class="fw-semibold text-nowrap">{{ $v->label() }}</td>
                            <td class="small">
                                <div>{{ $v->applies_to ? collect($v->applies_to)->map(fn ($t) => \App\Models\Voucher::PURCHASE_TYPES[$t] ?? $t)->implode(', ') : 'Semua pembelian' }}</div>
                                @if($v->plan_ids)<div class="text-muted">Paket: {{ collect($v->plan_ids)->map(fn ($id) => $planNames[$id] ?? '#' . $id)->implode(', ') }}</div>@endif
                                @if($v->billing_cycle)<div class="text-muted">Hanya {{ strtolower(\App\Models\Voucher::CYCLES[$v->billing_cycle]) }}</div>@endif
                                @if($v->min_purchase)<div class="text-muted">Min. {{ $rp($v->min_purchase) }}</div>@endif
                                <div class="text-muted">{{ $v->per_company_limit ? 'Maks. ' . $v->per_company_limit . '× per perusahaan' : 'Tanpa batas per perusahaan' }}</div>
                            </td>
                            <td class="small text-nowrap">
                                {{ $v->starts_at?->format('d/m/Y H:i') ?? 'Sekarang' }}<br>
                                <span class="text-muted">s/d {{ $v->ends_at?->format('d/m/Y H:i') ?? 'tanpa batas' }}</span>
                            </td>
                            <td class="text-center small">
                                <b>{{ $v->paid_count }}</b>{{ $v->usage_limit ? ' / ' . $v->usage_limit : '' }}
                                @if($v->paid_discount)<div class="text-muted">{{ $rp($v->paid_discount) }}</div>@endif
                            </td>
                            <td><span class="badge bg-{{ $color }}">{{ $st }}</span></td>
                            <td class="text-end pe-3 text-nowrap">
                                <a href="{{ route('backoffice.vouchers.edit', $v) }}" class="btn btn-sm btn-outline-primary" title="Ubah"><i class="bi bi-pencil"></i></a>
                                <form method="POST" action="{{ route('backoffice.vouchers.toggle', $v) }}" class="d-inline">
                                    @csrf
                                    <button class="btn btn-sm {{ $v->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}" title="{{ $v->is_active ? 'Nonaktifkan' : 'Aktifkan' }}">
                                        <i class="bi {{ $v->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                    </button>
                                </form>
                                @if(!$v->paid_count)
                                    <form method="POST" action="{{ route('backoffice.vouchers.destroy', $v) }}" class="d-inline" onsubmit="return confirm('Hapus voucher {{ $v->code }}?')">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada voucher.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="small text-muted mt-2">"Dipakai" = transaksi lunas (angka bawah = total potongan). Transaksi yang menunggu pembayaran ikut dihitung saat mengecek kuota.</div>
</div>
@endsection
