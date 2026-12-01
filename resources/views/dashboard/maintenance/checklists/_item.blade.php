@php
    $type = $item['type'] ?? 'ok';
    $num = fn ($v) => ($v === null || $v === '') ? '' : (string) (0 + (float) $v);
@endphp
<div class="ck-item" data-type="{{ $type }}">
    <div class="d-flex gap-2 align-items-start">
        <span class="ck-grip pt-1" title="{{ __('Tarik untuk mengubah urutan') }}"><i class="bi bi-grip-vertical"></i></span>
        <div class="flex-grow-1">
            <div class="row g-2">
                <div class="col-md-7">
                    <input type="text" name="items[{{ $i }}][label]" class="form-control form-control-sm" maxlength="200" required value="{{ $item['label'] ?? '' }}" placeholder="{{ __('Nama butir, mis. Filter udara dibersihkan') }}">
                </div>
                <div class="col-md-5">
                    <select name="items[{{ $i }}][type]" class="form-select form-select-sm js-type">
                        @foreach(\App\Models\ChecklistTemplateItem::TYPES as $k => $label)
                            <option value="{{ $k }}" @selected($type === $k)>{{ __($label) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-12 ck-num-only">
                    <div class="row g-2">
                        <div class="col-4"><input type="text" name="items[{{ $i }}][unit]" class="form-control form-control-sm" maxlength="20" value="{{ $item['unit'] ?? '' }}" placeholder="{{ __('Satuan, mis. psi') }}"></div>
                        <div class="col-4"><input type="number" step="any" name="items[{{ $i }}][min_value]" class="form-control form-control-sm" value="{{ $num($item['min_value'] ?? null) }}" placeholder="{{ __('Normal min') }}"></div>
                        <div class="col-4"><input type="number" step="any" name="items[{{ $i }}][max_value]" class="form-control form-control-sm" value="{{ $num($item['max_value'] ?? null) }}" placeholder="{{ __('Normal maks') }}"></div>
                    </div>
                </div>
                <div class="col-md-9">
                    <input type="text" name="items[{{ $i }}][help]" class="form-control form-control-sm" maxlength="255" value="{{ $item['help'] ?? '' }}" placeholder="{{ __('Petunjuk untuk teknisi (opsional)') }}">
                </div>
                <div class="col-md-3 d-flex align-items-center">
                    <div class="form-check m-0">
                        <input class="form-check-input" type="checkbox" name="items[{{ $i }}][required]" value="1" id="req{{ $i }}" @checked(!empty($item['required']))>
                        <label class="form-check-label small" for="req{{ $i }}">{{ __('Wajib') }}</label>
                    </div>
                </div>
            </div>
        </div>
        <button type="button" class="btn btn-sm btn-light js-del" title="{{ __('Hapus butir') }}"><i class="bi bi-x-lg"></i></button>
    </div>
</div>
