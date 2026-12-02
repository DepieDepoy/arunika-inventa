@extends('backoffice.layouts.app')

@section('title', 'Pajak')

@section('content')
@include('backoffice.partials.style')
@php
    $rate = (float) old('rate', $s['rate']);
    $sample = 1000000;
@endphp

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="cms-card p-3 p-md-4 mb-4">
        <span class="cms-badge"><i class="bi bi-percent"></i> Pengaturan</span>
        <h4 class="mb-1 mt-2">Pajak pembelian paket</h4>
        <div class="text-muted small" style="max-width:680px">
            Pajak ditambahkan di atas harga saat pelanggan membeli / memperpanjang paket, upgrade, dan tambah kapasitas
            (setelah potongan voucher). Rinciannya tampil di halaman Langganan, popup DOKU, dan invoice.
            Perubahan hanya berlaku untuk <b>transaksi baru</b>.
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="row g-4">
        <div class="col-xl-7">
            <form method="POST" action="{{ route('backoffice.settings.tax.update') }}" class="cms-card p-3 p-md-4">
                @csrf
                <div class="form-check form-switch mb-1">
                    <input class="form-check-input" type="checkbox" role="switch" name="enabled" value="1" id="taxOn" @checked(old('enabled', $s['enabled']))>
                    <label class="form-check-label fw-bold" for="taxOn">Kenakan pajak saat pembelian</label>
                </div>
                <div class="small text-muted mb-4">Bila dimatikan, pelanggan membayar harga paket tanpa pajak.</div>

                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label fw-bold" for="taxName">Nama pajak</label>
                        <input type="text" class="form-control" id="taxName" name="name" maxlength="30" value="{{ old('name', $s['name']) }}" required>
                        <div class="form-text">Tampil di invoice, mis. "PPN".</div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-bold" for="taxRate">Tarif (%)</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="taxRate" name="rate" min="0" max="100" step="0.01" value="{{ rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') }}" required>
                            <span class="input-group-text">%</span>
                        </div>
                        <div class="form-text">PPN saat ini 11%.</div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary mt-4"><i class="bi bi-save me-1"></i> Simpan</button>
            </form>
        </div>

        <div class="col-xl-5">
            <div class="cms-card p-3 p-md-4">
                <h6 class="mb-3"><i class="bi bi-calculator me-1"></i> Contoh perhitungan</h6>
                <table class="table table-sm mb-0 small">
                    <tr><td>Harga paket</td><td class="text-end">Rp{{ number_format($sample, 0, ',', '.') }}</td></tr>
                    <tr><td>Voucher 10%</td><td class="text-end text-success">−Rp{{ number_format($sample * 0.1, 0, ',', '.') }}</td></tr>
                    <tr><td>Dasar pengenaan pajak</td><td class="text-end">Rp{{ number_format($sample * 0.9, 0, ',', '.') }}</td></tr>
                    <tr><td id="exLabel">{{ $s['name'] }} {{ rtrim(rtrim(number_format($rate, 2, ',', '.'), '0'), ',') }}%</td><td class="text-end" id="exTax">Rp{{ number_format(round($sample * 0.9 * $rate / 100), 0, ',', '.') }}</td></tr>
                    <tr class="fw-bold"><td>Total dibayar</td><td class="text-end" id="exTotal">Rp{{ number_format($sample * 0.9 + round($sample * 0.9 * $rate / 100), 0, ',', '.') }}</td></tr>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const on = document.getElementById('taxOn');
    const name = document.getElementById('taxName');
    const rate = document.getElementById('taxRate');
    const base = {{ $sample * 0.9 }};
    const rp = v => 'Rp' + Math.round(v).toLocaleString('id-ID');
    function render() {
        const r = on.checked ? (parseFloat(rate.value) || 0) : 0;
        const tax = Math.round(base * r / 100);
        document.getElementById('exLabel').textContent = (name.value || 'Pajak') + ' ' + r.toLocaleString('id-ID') + '%';
        document.getElementById('exTax').textContent = rp(tax);
        document.getElementById('exTotal').textContent = rp(base + tax);
    }
    [on, name, rate].forEach(el => el.addEventListener('input', render));
    on.addEventListener('change', render);
    render();
})();
</script>
@endsection
