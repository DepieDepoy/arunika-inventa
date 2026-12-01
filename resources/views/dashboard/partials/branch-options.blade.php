{{--
    Opsi <select> cabang. Pada Multi-PT setiap opsi membawa data PT sehingga
    select ber-atribut data-branch-tree tampil dua langkah (PT → cabang),
    lihat public/assets/js/branch-tree.js.

    @include('dashboard.partials.branch-options', ['branches' => $branches, 'selected' => $id])
--}}
@foreach(\App\Support\BranchAccess::treeIfMulti($branches) as $__branch)
    <option value="{{ $__branch->id }}" @selected((string) ($selected ?? '') === (string) $__branch->id)
        @if($__branch->entity_id) data-entity="{{ $__branch->entity_id }}" data-entity-name="{{ $__branch->entity_name }}" @endif>{{ $__branch->label() }}</option>
@endforeach
