{{-- Hasil checklist maintenance (salinan saat diisi). --}}
<div class="border rounded-3 overflow-hidden">
    <div class="d-flex flex-wrap justify-content-between gap-2 align-items-center px-3 py-2" style="background:var(--bs-tertiary-bg, #f4f7fb)">
        <div class="fw-bold"><i class="bi bi-ui-checks me-1 text-primary"></i>{{ $checklist->template_name }}</div>
        @if($checklist->issues_count)
            <span class="badge bg-danger-subtle text-danger">{{ __(':p1 butir perlu perhatian', ['p1' => $checklist->issues_count]) }}</span>
        @else
            <span class="badge bg-success-subtle text-success">{{ __('Semua butir normal') }}</span>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <tbody>
            @foreach($checklist->answers as $a)
                <tr class="{{ $a->is_issue ? 'table-danger' : '' }}">
                    <td style="width:55%">{{ $a->label }}@if($a->rangeLabel())<div class="small text-muted">{{ __('Normal: :p1', ['p1' => $a->rangeLabel()]) }}</div>@endif</td>
                    <td class="fw-semibold">
                        @if($a->type === 'photo' && $a->photo_path)
                            <a href="{{ asset('storage/' . $a->photo_path) }}" target="_blank"><img src="{{ asset('storage/' . $a->photo_path) }}" alt="" style="height:56px;border-radius:8px"></a>
                        @else
                            {{ $a->display() }}
                        @endif
                        @if($a->is_issue)<i class="bi bi-exclamation-triangle-fill text-danger ms-1"></i>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="small text-muted px-3 py-2">{{ __('Diisi oleh :p1 · :p2', ['p1' => $checklist->filler?->name ?? '—', 'p2' => $checklist->created_at?->translatedFormat('d M Y H:i')]) }}</div>
</div>
