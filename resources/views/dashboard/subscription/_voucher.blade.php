{{-- Kolom kode voucher (opsional). $type = subscription | upgrade | addon --}}
@if($hasVouchers ?? false)
    <div class="voucher-box {{ $class ?? 'mt-3' }}" data-purchase-type="{{ $type }}">
        <label class="form-label small fw-semibold text-muted mb-1">
            <i class="bi bi-ticket-perforated me-1"></i>{{ __('Kode voucher') }}
        </label>
        <div class="input-group input-group-sm" style="max-width: 360px">
            <input type="text" name="voucher_code" class="form-control text-uppercase voucher-input"
                   maxlength="40" placeholder="{{ __('Opsional') }}" autocomplete="off">
            <button type="button" class="btn btn-outline-primary voucher-apply">{{ __('Pakai') }}</button>
        </div>
        <div class="small mt-1 voucher-msg"></div>
    </div>
@endif
