{{-- Isian checklist maintenance (template dari kategori / subkategori aset). --}}
<style>
    .ck-box { border:1px solid rgba(31,95,191,.25); background:#f5f9ff; border-radius:12px; padding:14px; }
    .ck-item { padding:10px 0; border-top:1px dashed rgba(15,27,45,.12); }
    .ck-item:first-of-type { border-top:0; }
    .ck-label { font-weight:600; font-size:.88rem; }
    .ck-help { font-size:.74rem; color:#8592a6; }
    .ck-seg { display:inline-flex; gap:6px; flex-wrap:wrap; }
    .ck-seg input { display:none; }
    .ck-seg label { border:1px solid #d9dee3; border-radius:999px; padding:4px 14px; font-size:.82rem; cursor:pointer; background:#fff; }
    .ck-seg input:checked + label.good { background:#dcfce7; border-color:#16a34a; color:#166534; font-weight:700; }
    .ck-seg input:checked + label.bad { background:#fee2e2; border-color:#dc2626; color:#991b1b; font-weight:700; }
    .ck-num.out { border-color:#dc2626; background:#fff5f5; }
</style>
<div class="ck-box mb-3">
    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
        <div>
            <div class="fw-bold"><i class="bi bi-ui-checks me-1 text-primary"></i>{{ $template->name }}</div>
            <div class="ck-help">{{ __('Checklist wajib untuk jenis aset ini. Butir bertanda * harus diisi.') }}</div>
        </div>
    </div>

    @foreach($template->items as $item)
        <div class="ck-item">
            <div class="ck-label">{{ $item->label }}@if($item->required) <span class="text-danger">*</span>@endif</div>
            @if($item->help)<div class="ck-help">{{ $item->help }}</div>@endif
            <div class="mt-1">
                @switch($item->type)
                    @case('ok')
                        <div class="ck-seg">
                            <input type="radio" name="checklist[{{ $item->id }}]" value="ok" id="ck{{ $item->id }}a"><label for="ck{{ $item->id }}a" class="good">{{ __('OK') }}</label>
                            <input type="radio" name="checklist[{{ $item->id }}]" value="not_ok" id="ck{{ $item->id }}b"><label for="ck{{ $item->id }}b" class="bad">{{ __('Tidak OK') }}</label>
                        </div>
                        @break
                    @case('yesno')
                        <div class="ck-seg">
                            <input type="radio" name="checklist[{{ $item->id }}]" value="yes" id="ck{{ $item->id }}a"><label for="ck{{ $item->id }}a" class="good">{{ __('Ya') }}</label>
                            <input type="radio" name="checklist[{{ $item->id }}]" value="no" id="ck{{ $item->id }}b"><label for="ck{{ $item->id }}b" class="bad">{{ __('Tidak') }}</label>
                        </div>
                        @break
                    @case('number')
                        <div class="input-group input-group-sm" style="max-width:260px">
                            <input type="number" step="any" name="checklist[{{ $item->id }}]" class="form-control ck-num"
                                   data-min="{{ $item->min_value }}" data-max="{{ $item->max_value }}">
                            @if($item->unit)<span class="input-group-text">{{ $item->unit }}</span>@endif
                        </div>
                        @if($item->min_value !== null || $item->max_value !== null)
                            <div class="ck-help">{{ __('Normal: :p1', ['p1' => \App\Models\MaintenanceChecklistAnswer::formatNumber($item->min_value) . '–' . \App\Models\MaintenanceChecklistAnswer::formatNumber($item->max_value) . ' ' . $item->unit]) }}</div>
                        @endif
                        @break
                    @case('photo')
                        <input type="file" name="checklist_photo[{{ $item->id }}]" class="form-control form-control-sm" accept="image/jpeg,image/png" capture="environment">
                        @break
                    @default
                        <textarea name="checklist[{{ $item->id }}]" class="form-control form-control-sm" rows="2" maxlength="490"></textarea>
                @endswitch
            </div>
        </div>
    @endforeach
</div>
<script>
    // Tandai merah angka di luar batas normal.
    document.querySelectorAll('.ck-num').forEach(function (el) {
        el.addEventListener('input', function () {
            var v = parseFloat(el.value), min = parseFloat(el.dataset.min), max = parseFloat(el.dataset.max);
            el.classList.toggle('out', !isNaN(v) && ((!isNaN(min) && v < min) || (!isNaN(max) && v > max)));
        });
    });
</script>
