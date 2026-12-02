{{-- Form voucher (baru / ubah). $v = Voucher|null --}}
@php
    $type = old('type', $v?->type ?? 'percent');
    $applies = old('applies_to', $v?->applies_to ?? array_keys(\App\Models\Voucher::PURCHASE_TYPES));
    $planIds = array_map('intval', (array) old('plan_ids', $v?->plan_ids ?? []));
    $num = fn ($x) => $x === null ? '' : rtrim(rtrim(number_format((float) $x, 2, '.', ''), '0'), '.');
@endphp
<form method="POST" action="{{ $action }}">
    @csrf
    <div class="row g-3">
        <div class="col-md-4">
            <label class="form-label fw-bold">Kode voucher</label>
            <input type="text" name="code" class="form-control text-uppercase" maxlength="40" required
                   value="{{ old('code', $v?->code) }}" placeholder="HREXPO2026">
            <div class="form-text">Huruf, angka, - dan _. Diketik pelanggan saat bayar.</div>
        </div>
        <div class="col-md-8">
            <label class="form-label fw-bold">Nama / keterangan</label>
            <input type="text" name="name" class="form-control" maxlength="120" required
                   value="{{ old('name', $v?->name) }}" placeholder="Promo HR Expo 2026">
        </div>

        <div class="col-md-4">
            <label class="form-label fw-bold">Jenis potongan</label>
            <select name="type" class="form-select voucher-type">
                @foreach(\App\Models\Voucher::TYPES as $k => $label)
                    <option value="{{ $k }}" @selected($type === $k)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label fw-bold">Nilai potongan</label>
            <div class="input-group">
                <span class="input-group-text v-fixed {{ $type === 'percent' ? 'd-none' : '' }}">Rp</span>
                <input type="text" inputmode="decimal" name="value" class="form-control" required
                       value="{{ old('value', $type === 'fixed' && $v ? number_format((float) $v->value, 0, ',', '.') : $num($v?->value)) }}">
                <span class="input-group-text v-percent {{ $type === 'percent' ? '' : 'd-none' }}">%</span>
            </div>
        </div>
        <div class="col-md-4 v-percent {{ $type === 'percent' ? '' : 'd-none' }}">
            <label class="form-label fw-bold">Maks. potongan <span class="text-muted fw-normal">(opsional)</span></label>
            <div class="input-group">
                <span class="input-group-text">Rp</span>
                <input type="number" data-money name="max_discount" class="form-control" min="1" value="{{ old('max_discount', $v?->max_discount !== null ? (int) $v->max_discount : '') }}">
            </div>
        </div>

        <div class="col-md-4">
            <label class="form-label fw-bold">Min. pembelian <span class="text-muted fw-normal">(opsional)</span></label>
            <div class="input-group">
                <span class="input-group-text">Rp</span>
                <input type="number" data-money name="min_purchase" class="form-control" min="0" value="{{ old('min_purchase', $v?->min_purchase !== null ? (int) $v->min_purchase : '') }}">
            </div>
            <div class="form-text">Dihitung dari harga sebelum pajak.</div>
        </div>
        <div class="col-md-4">
            <label class="form-label fw-bold">Mulai berlaku <span class="text-muted fw-normal">(opsional)</span></label>
            <input type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at', $v?->starts_at?->format('Y-m-d\TH:i')) }}">
        </div>
        <div class="col-md-4">
            <label class="form-label fw-bold">Berakhir <span class="text-muted fw-normal">(opsional)</span></label>
            <input type="datetime-local" name="ends_at" class="form-control" value="{{ old('ends_at', $v?->ends_at?->format('Y-m-d\TH:i')) }}">
        </div>

        <div class="col-md-4">
            <label class="form-label fw-bold">Kuota total <span class="text-muted fw-normal">(opsional)</span></label>
            <input type="number" name="usage_limit" class="form-control" min="1" value="{{ old('usage_limit', $v?->usage_limit) }}" placeholder="Tanpa batas">
        </div>
        <div class="col-md-4">
            <label class="form-label fw-bold">Maks. per perusahaan</label>
            <input type="number" name="per_company_limit" class="form-control" min="1" value="{{ old('per_company_limit', $v ? $v->per_company_limit : 1) }}" placeholder="Tanpa batas">
            <div class="form-text">Kosongkan bila boleh dipakai berkali-kali.</div>
        </div>
        <div class="col-md-4">
            <label class="form-label fw-bold">Siklus pembayaran</label>
            <select name="billing_cycle" class="form-select">
                <option value="">Bulanan &amp; tahunan</option>
                @foreach(\App\Models\Voucher::CYCLES as $k => $label)
                    <option value="{{ $k }}" @selected(old('billing_cycle', $v?->billing_cycle) === $k)>Hanya {{ strtolower($label) }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-md-6">
            <label class="form-label fw-bold d-block">Berlaku untuk</label>
            @foreach(\App\Models\Voucher::PURCHASE_TYPES as $k => $label)
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="applies_to[]" value="{{ $k }}" id="ap{{ $k }}{{ $v?->id }}" @checked(in_array($k, (array) $applies, true))>
                    <label class="form-check-label" for="ap{{ $k }}{{ $v?->id }}">{{ $label }}</label>
                </div>
            @endforeach
            <div class="form-text">Tidak dicentang semua = berlaku untuk semua jenis.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-bold d-block">Paket</label>
            @foreach($plans as $plan)
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="plan_ids[]" value="{{ $plan->id }}" id="pl{{ $plan->id }}{{ $v?->id }}" @checked(in_array((int) $plan->id, $planIds, true))>
                    <label class="form-check-label" for="pl{{ $plan->id }}{{ $v?->id }}">{{ $plan->plan_name }}</label>
                </div>
            @endforeach
            <div class="form-text">Kosongkan = semua paket. Untuk upgrade dicek dari paket tujuan.</div>
        </div>

        <div class="col-12">
            <label class="form-label fw-bold">Catatan internal <span class="text-muted fw-normal">(opsional)</span></label>
            <input type="text" name="description" class="form-control" maxlength="255" value="{{ old('description', $v?->description) }}">
        </div>
    </div>

    <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i> {{ $submit }}</button>
        @if($v)
            <a href="{{ route('backoffice.vouchers.index') }}" class="btn btn-outline-secondary">Batal</a>
        @endif
    </div>
</form>

@once
<script>
document.addEventListener('change', function (e) {
    if (!e.target.classList.contains('voucher-type')) return;
    const form = e.target.closest('form');
    const pct = e.target.value === 'percent';
    form.querySelectorAll('.v-percent').forEach(el => el.classList.toggle('d-none', !pct));
    form.querySelectorAll('.v-fixed').forEach(el => el.classList.toggle('d-none', pct));
});
</script>
@endonce
