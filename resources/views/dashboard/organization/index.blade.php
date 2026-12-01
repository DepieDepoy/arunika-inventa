@extends('dashboard.layouts.wrapper')

@section('title', __('Struktur Organisasi'))

@section('content')
@php
    $tabs = [
        'members' => ['bi-people', __('Karyawan')],
        'levels' => ['bi-bar-chart-steps', __('Level Jabatan')],
        'departments' => ['bi-diagram-3', __('Departemen')],
        'rules' => ['bi-signpost-split', __('Aturan Approval')],
        'import' => ['bi-file-earmark-arrow-up', __('Import Excel')],
    ];
    $levelsDesc = $levels->sortByDesc('rank')->values();
    $reasonLabel = ['chain' => __('atasan'), 'department_head' => __('kepala departemen'), 'top_level' => __('level tertinggi')];
@endphp
<style>
    .og-card { background:var(--bs-body-bg); border:1px solid rgba(15,27,45,.08); border-radius:16px; box-shadow:0 1px 2px rgba(15,27,45,.04), 0 8px 24px -16px rgba(15,27,45,.16); }
    .og-tabs { display:flex; flex-wrap:wrap; gap:6px; }
    .og-tabs a { font-size:.82rem; font-weight:700; padding:7px 14px; border-radius:999px; background:var(--bs-tertiary-bg, #f4f7fb); color:inherit; text-decoration:none; border:1px solid transparent; }
    .og-tabs a.on { border-color:#1f5fbf; color:#1f5fbf; background:#e8f0fd; }
    .og-stats { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:10px; }
    .og-stats a { background:var(--bs-tertiary-bg, #f4f7fb); border-radius:12px; padding:10px 14px; color:inherit; text-decoration:none; }
    .og-stats small { display:block; font-size:.68rem; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:#8592a6; }
    .og-stats b { font-size:1.2rem; }
    .og-stats .warn b { color:#b45309; }
    @media (max-width: 767.98px) { .og-stats { grid-template-columns:repeat(2, minmax(0,1fr)); } }
    .og-table td, .og-table th { vertical-align:middle; font-size:.86rem; }
    .og-muted { color:#8592a6; font-size:.78rem; }
    .og-level { display:flex; align-items:center; gap:10px; padding:10px 14px; border-top:1px solid rgba(15,27,45,.08); }
    .og-level:first-child { border-top:0; }
    .og-grip { cursor:grab; color:#8592a6; font-size:1.15rem; padding:4px 2px; touch-action:none; }
    .og-grip:active { cursor:grabbing; }
    .og-level.og-ghost { background:#e8f0fd; opacity:.7; }
    .og-level.og-drag { box-shadow:0 10px 24px -12px rgba(15,27,45,.35); background:var(--bs-body-bg); }
    .og-rank { width:34px; height:34px; border-radius:10px; display:grid; place-items:center; font-weight:800; background:#e8f0fd; color:#1f5fbf; flex:none; }
    .og-step { border:1px solid rgba(15,27,45,.1); border-radius:12px; padding:12px; display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
    .og-step .num { font-weight:800; color:#1f5fbf; min-width:70px; }
    .og-chain { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
    .og-chain span.box { padding:6px 12px; border-radius:10px; background:#dcfce7; color:#166534; font-size:.82rem; }
    .og-chain span.req { background:#eef2f7; color:#334155; }
    .og-lock { text-align:center; padding:40px 20px; }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="og-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
            <div>
                <h4 class="mb-1 fw-bold"><i class="bi bi-diagram-3 me-1 text-primary"></i>{{ __('Struktur Organisasi') }}</h4>
                <div class="text-muted small">{{ __('Atur level jabatan, departemen, dan atasan langsung karyawan. Data ini dipakai untuk approval berjenjang.') }}</div>
            </div>
            <a href="{{ route('approvals.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-check2-square me-1"></i>{{ __('Persetujuan Saya') }}</a>
        </div>

        <div class="og-stats mt-3">
            <a href="{{ route('organization.index', ['tab' => 'members']) }}"><small>{{ __('Karyawan') }}</small><b>{{ $stats['users'] }}</b></a>
            <a href="{{ route('organization.index', ['tab' => 'members', 'filter' => 'no_level']) }}" class="{{ $stats['no_level'] ? 'warn' : '' }}"><small>{{ __('Belum ada level') }}</small><b>{{ $stats['no_level'] }}</b></a>
            <a href="{{ route('organization.index', ['tab' => 'members', 'filter' => 'no_department']) }}" class="{{ $stats['no_department'] ? 'warn' : '' }}"><small>{{ __('Belum ada departemen') }}</small><b>{{ $stats['no_department'] }}</b></a>
            <a href="{{ route('organization.index', ['tab' => 'members', 'filter' => 'no_superior']) }}" class="{{ $stats['no_superior'] ? 'warn' : '' }}"><small>{{ __('Belum ada atasan') }}</small><b>{{ $stats['no_superior'] }}</b></a>
        </div>

        <div class="og-tabs mt-3">
            @foreach($tabs as $k => [$icon, $label])
                <a href="{{ route('organization.index', ['tab' => $k]) }}" class="{{ $tab === $k ? 'on' : '' }}"><i class="bi {{ $icon }} me-1"></i>{{ $label }}</a>
            @endforeach
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check2-circle me-1"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-1"></i> {{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    {{-- ===================== KARYAWAN ===================== --}}
    @if($tab === 'members')
        <div class="og-card p-3">
            <form method="GET" class="d-flex flex-wrap gap-2 mb-3">
                <input type="hidden" name="tab" value="members">
                <input type="text" name="q" value="{{ $q }}" class="form-control form-control-sm" style="max-width:260px" placeholder="{{ __('Cari nama, NIK, jabatan') }}">
                <div style="width:260px;max-width:100%">
                <select name="filter" class="form-select form-select-sm js-search-local">
                    <option value="">{{ __('Semua karyawan') }}</option>
                    <option value="no_level" @selected($filter === 'no_level')>{{ __('Belum ada level') }}</option>
                    <option value="no_department" @selected($filter === 'no_department')>{{ __('Belum ada departemen') }}</option>
                    <option value="no_superior" @selected($filter === 'no_superior')>{{ __('Belum ada atasan') }}</option>
                    @foreach($departments as $d)
                        <option value="{{ $d->id }}" @selected($filter === (string) $d->id)>{{ __('Departemen') }}: {{ $d->name }}</option>
                    @endforeach
                </select>
                </div>
                <button class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button>
            </form>

            <div class="table-responsive">
                <table class="table og-table mb-0">
                    <thead><tr>
                        <th>{{ __('Karyawan') }}</th><th>{{ __('Jabatan') }}</th><th>{{ __('Level') }}</th><th>{{ __('Departemen') }}</th><th>{{ __('Atasan langsung') }}</th><th></th>
                    </tr></thead>
                    <tbody>
                    @forelse($members as $m)
                        <tr>
                            <td><b>{{ $m->name }}</b><div class="og-muted">{{ $m->nik }} · {{ $m->role?->role_name }}</div></td>
                            <td>{{ $m->job_title ?: '—' }}</td>
                            <td>{!! $m->jobLevel ? e($m->jobLevel->name) : '<span class="og-muted">—</span>' !!}</td>
                            <td>{!! $m->department ? e($m->department->name) : '<span class="og-muted">—</span>' !!}</td>
                            <td>{!! $m->superior ? e($m->superior->name) : '<span class="og-muted">—</span>' !!}</td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-primary js-edit-member"
                                        data-action="{{ route('organization.members.update', $m->id) }}"
                                        data-name="{{ $m->name }}" data-title="{{ $m->job_title }}"
                                        data-level="{{ $m->job_level_id }}" data-department="{{ $m->department_id }}" data-superior="{{ $m->superior_id }}" data-superior-name="{{ $m->superior?->name }}" data-id="{{ $m->id }}">
                                    <i class="bi bi-pencil-square"></i>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">{{ __('Tidak ada karyawan.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($members->hasPages())<div class="mt-3">{{ $members->links() }}</div>@endif
        </div>

        <div class="modal fade" id="memberModal" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" class="modal-content" id="memberForm">
                    @csrf
                    <div class="modal-header"><h5 class="modal-title fw-bold" id="memberName"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label small fw-bold">{{ __('Jabatan') }}</label>
                            <input type="text" name="job_title" class="form-control" maxlength="100" placeholder="{{ __('mis. HR Manager') }}">
                            <div class="og-muted mt-1">{{ __('Nama posisi (teks bebas), mis. HR Manager, Teknisi AC.') }}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">{{ __('Level') }}</label>
                            <select name="job_level_id" class="form-select js-search-local">
                                <option value="">—</option>
                                @foreach($levelsDesc as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                            </select>
                            <div class="og-muted mt-1">{{ __('Tingkatan untuk approval. HR Manager & IT Manager sama-sama level Manager.') }}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">{{ __('Departemen') }}</label>
                            <select name="department_id" class="form-select js-search-local">
                                <option value="">—</option>
                                @foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label small fw-bold">{{ __('Atasan langsung') }}</label>
                            <select name="superior_id" class="form-select js-user-search"></select>
                            <div class="og-muted mt-1">{{ __('Ketik nama, NIK, atau jabatan. Karyawan ini dan bawahannya tidak ditampilkan.') }}</div>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Batal') }}</button><button class="btn btn-primary">{{ __('Simpan') }}</button></div>
                </form>
            </div>
        </div>
    @endif

    {{-- ===================== LEVEL ===================== --}}
    @if($tab === 'levels')
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="og-card">
                    <div class="p-3 border-bottom">
                        <h6 class="fw-bold mb-1">{{ __('Urutan level (teratas = paling tinggi)') }}</h6>
                        <div class="og-muted">{{ __('Aturan approval membandingkan urutan, bukan nama. Nama dan urutan bebas diubah kapan saja.') }}</div>
                        <div class="og-muted mt-1"><i class="bi bi-arrows-move me-1"></i>{{ __('Tarik ikon di kiri untuk mengubah urutan; tersimpan otomatis.') }} <span id="levelSaved" class="text-success fw-semibold d-none"><i class="bi bi-check2"></i> {{ __('Urutan tersimpan') }}</span></div>
                    </div>
                    <div id="levelList" data-url="{{ route('organization.levels.reorder') }}">
                    @forelse($levelsDesc as $l)
                        <div class="og-level" data-id="{{ $l->id }}">
                            <span class="og-grip" title="{{ __('Tarik untuk mengubah urutan') }}"><i class="bi bi-grip-vertical"></i></span>
                            <span class="og-rank">{{ $l->rank }}</span>
                            <form method="POST" action="{{ route('organization.levels.update', $l->id) }}" class="d-flex gap-2 flex-grow-1">
                                @csrf
                                <input type="text" name="name" value="{{ $l->name }}" class="form-control form-control-sm" maxlength="60" required>
                                <button class="btn btn-sm btn-outline-primary" title="{{ __('Simpan') }}"><i class="bi bi-check2"></i></button>
                            </form>
                            <span class="og-muted text-nowrap">{{ __(':p1 org', ['p1' => $l->users_count]) }}</span>
                            <form method="POST" action="{{ route('organization.levels.destroy', $l->id) }}" class="m-0" onsubmit="return confirm(@js(__('Hapus level ini?')))">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="{{ __('Hapus') }}"><i class="bi bi-trash"></i></button></form>
                        </div>
                    @empty
                        <div class="p-4 text-center text-muted">{{ __('Belum ada level. Pilih template di samping atau tambah sendiri.') }}</div>
                    @endforelse
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="og-card p-3 mb-4">
                    <h6 class="fw-bold">{{ __('Tambah level') }}</h6>
                    <form method="POST" action="{{ route('organization.levels.store') }}" class="d-flex gap-2">
                        @csrf
                        <input type="text" name="name" class="form-control" maxlength="60" required placeholder="{{ __('mis. Junior Supervisor') }}">
                        <button class="btn btn-primary text-nowrap"><i class="bi bi-plus-lg"></i> {{ __('Tambah') }}</button>
                    </form>
                    <div class="og-muted mt-2">{{ __('Level baru masuk di urutan teratas; geser ke posisi yang benar.') }}</div>
                </div>
                @if($levels->isEmpty())
                    <div class="og-card p-3">
                        <h6 class="fw-bold">{{ __('Mulai dari template') }}</h6>
                        @foreach($templates as $key => $names)
                            <form method="POST" action="{{ route('organization.levels.template') }}" class="border rounded-3 p-3 mb-2">
                                @csrf
                                <input type="hidden" name="template" value="{{ $key }}">
                                <div class="fw-semibold mb-1">{{ $key === 'simple' ? __('Sederhana') : __('Detail') }} ({{ count($names) }} {{ __('level') }})</div>
                                <div class="og-muted mb-2">{{ implode(' → ', $names) }}</div>
                                <button class="btn btn-sm btn-outline-primary">{{ __('Pakai template ini') }}</button>
                            </form>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- ===================== DEPARTEMEN ===================== --}}
    @if($tab === 'departments')
        @php
            // Untuk pilihan induk: departemen itu sendiri & semua sub-departemennya disembunyikan.
            $childrenOf = $departments->groupBy('parent_id');
            $descendants = function ($id) use (&$descendants, $childrenOf) {
                $ids = [$id];
                foreach ($childrenOf->get($id, collect()) as $child) {
                    $ids = array_merge($ids, $descendants($child->id));
                }
                return $ids;
            };
        @endphp
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="og-card">
                    <div class="table-responsive">
                        <table class="table og-table mb-0">
                            <thead><tr><th>{{ __('Departemen') }}</th><th>{{ __('Induk') }}</th><th>{{ __('Kepala departemen') }}</th><th>{{ __('Karyawan') }}</th><th></th></tr></thead>
                            <tbody>
                            @forelse($departments as $d)
                                <tr>
                                    <td><b>{{ $d->name }}</b>@if($d->code)<div class="og-muted">{{ $d->code }}</div>@endif</td>
                                    <td>{{ $d->parent?->name ?? '—' }}</td>
                                    <td>{!! $d->head ? e($d->head->name) : '<span class="og-muted">—</span>' !!}</td>
                                    <td>{{ $d->users_count }}</td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-primary js-edit-dept"
                                                data-action="{{ route('organization.departments.update', $d->id) }}"
                                                data-name="{{ $d->name }}" data-code="{{ $d->code }}" data-parent="{{ $d->parent_id }}"
                                                data-head="{{ $d->head_user_id }}" data-head-name="{{ $d->head?->name }}"
                                                data-exclude="{{ json_encode($descendants($d->id)) }}"><i class="bi bi-pencil-square"></i></button>
                                        <form method="POST" action="{{ route('organization.departments.destroy', $d->id) }}" class="d-inline" onsubmit="return confirm(@js(__('Hapus departemen ini?')))">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">{{ __('Belum ada departemen.') }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <form method="POST" action="{{ route('organization.departments.store') }}" class="og-card p-3" id="deptForm" data-store="{{ route('organization.departments.store') }}">
                    @csrf
                    <h6 class="fw-bold" id="deptTitle" data-add="{{ __('Tambah departemen') }}" data-edit="{{ __('Ubah departemen') }}">{{ __('Tambah departemen') }}</h6>
                    <div class="mb-2"><label class="form-label small fw-bold">{{ __('Nama') }}</label><input type="text" name="name" class="form-control" maxlength="100" required></div>
                    <div class="mb-2"><label class="form-label small fw-bold">{{ __('Kode (opsional)') }}</label><input type="text" name="code" class="form-control" maxlength="30" placeholder="{{ __('mis. HRD, HSE, IT') }}">
                        <div class="og-muted mt-1">{{ __('Singkatan untuk laporan / kecocokan dengan HRIS.') }}</div>
                    </div>
                    <div class="mb-2"><label class="form-label small fw-bold">{{ __('Induk (opsional)') }}</label>
                        <div class="og-muted mb-1">{{ __('Isi bila ini bagian / sub-departemen, mis. HSE di bawah HR & GA. Hanya pengelompokan; atasan tetap diatur per karyawan.') }}</div>
                        <select name="parent_id" class="form-select js-search-local" id="deptParent"
                                data-options="{{ json_encode($departments->map(fn ($d) => ['id' => $d->id, 'text' => $d->name])->values()) }}"><option value="">—</option></select>
                    </div>
                    <div class="mb-3"><label class="form-label small fw-bold">{{ __('Kepala departemen') }}</label>
                        <select name="head_user_id" class="form-select js-user-search"></select>
                        <div class="og-muted mt-1">{{ __('Menerima approval bila karyawan di departemen ini belum punya atasan.') }}</div>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary">{{ __('Simpan') }}</button>
                        <button type="button" class="btn btn-light d-none" id="deptReset">{{ __('Batal') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ===================== ATURAN APPROVAL ===================== --}}
    @if($tab === 'rules')
        @if(!$chainOn)
            <div class="og-card og-lock">
                <i class="bi bi-lock" style="font-size:2rem;color:#8592a6"></i>
                <h5 class="fw-bold mt-2">{{ __('Approval berjenjang belum termasuk paket Anda') }}</h5>
                <div class="text-muted small">{{ __('Struktur organisasi tetap bisa diisi. Upgrade paket untuk memakai approval mengikuti rantai atasan.') }}</div>
            </div>
        @else
            <div class="row g-4">
                <div class="col-lg-7 d-grid gap-4">
                    @foreach($processes as $processKey => [$processLabel, $switchLabel])
                    <form method="POST" action="{{ route('organization.rules.update') }}" class="og-card p-3 p-md-4">
                        @csrf
                        <input type="hidden" name="process" value="{{ $processKey }}">
                        <h6 class="fw-bold mb-1">{{ __($processLabel) }}</h6>
                        <div class="og-muted mb-3">
                            {{ __('Tiap tahap disetujui oleh atasan pertama di rantai pengaju yang levelnya minimal sesuai syarat. Level yang lebih rendah dilewati; bila rantai habis, dikirim ke level tertinggi.') }}
                            @unless($switches[$processKey])
                                <div class="text-warning fw-semibold mt-1"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Saklar ":p1" di Profil Perusahaan masih OFF, jadi aturan ini belum dipakai.', ['p1' => __($switchLabel)]) }}</div>
                            @endunless
                        </div>
                        @if($levels->isEmpty())
                            <div class="alert alert-warning mb-0">{{ __('Buat level jabatan terlebih dahulu.') }}</div>
                        @else
                            <div class="d-grid gap-2 js-step-list">
                                @foreach(($flowSteps[$processKey] ?: [null]) as $i => $levelId)
                                    <div class="og-step js-step">
                                        <span class="num">{{ __('Tahap') }} <span class="js-no">{{ $i + 1 }}</span></span>
                                        <span class="og-muted">{{ __('minimal level') }}</span>
                                        <select name="disposal_steps[]" class="form-select form-select-sm" style="max-width:240px">
                                            <option value="">—</option>
                                            @foreach($levelsDesc as $l)<option value="{{ $l->id }}" @selected((int) $levelId === (int) $l->id)>{{ $l->name }}</option>@endforeach
                                        </select>
                                        <button type="button" class="btn btn-sm btn-light js-remove ms-auto" title="{{ __('Hapus tahap') }}"><i class="bi bi-x-lg"></i></button>
                                    </div>
                                @endforeach
                            </div>
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <button type="button" class="btn btn-sm btn-outline-primary js-add-step"><i class="bi bi-plus-lg me-1"></i>{{ __('Tambah tahap') }}</button>
                                <button class="btn btn-sm btn-primary ms-auto">{{ __('Simpan aturan') }}</button>
                            </div>
                            <div class="og-muted mt-2">{{ __('Kosongkan semua tahap untuk mematikan approval berjenjang (kembali ke approval biasa berdasarkan hak akses).') }}</div>
                        @endif
                    </form>
                    @endforeach
                </div>
                <div class="col-lg-5">
                    <div class="og-card p-3 p-md-4">
                        <h6 class="fw-bold mb-1">{{ __('Pratinjau rantai approval') }}</h6>
                        <div class="og-muted mb-2">{{ __('Pilih karyawan untuk melihat siapa yang akan menyetujui pengajuannya.') }}</div>
                        <form method="GET" class="mb-3" id="previewForm">
                            <input type="hidden" name="tab" value="rules">
                            <select name="preview_user" class="form-select form-select-sm js-user-search" data-autosubmit="1">
                                @if($previewUser)<option value="{{ $previewUser->id }}" selected>{{ $previewUser->name }}{{ $previewUser->job_title ? ' · ' . $previewUser->job_title : '' }}</option>@endif
                            </select>
                        </form>
                        @if($previewUser)
                            @foreach($processes as $processKey => [$processLabel])
                                @php
                                    $pSteps = $flowSteps[$processKey] ?? [];
                                    $pChain = $previewChains[$processKey] ?? [];
                                @endphp
                                <div class="{{ $loop->first ? '' : 'border-top pt-3 mt-3' }}">
                                    <div class="fw-semibold small mb-2">
                                        {{ __($processLabel) }}
                                        @unless($switches[$processKey])<span class="badge bg-secondary-subtle text-secondary ms-1">{{ __('saklar OFF') }}</span>@endunless
                                    </div>
                                    @if(!$pSteps)
                                        <div class="og-muted">{{ __('Aturan belum diisi.') }}</div>
                                    @elseif(!$pChain)
                                        <div class="alert alert-warning small mb-0">{{ __('Tidak ada penyetuju yang ditemukan. Pengajuan akan memakai approval biasa (pengguna dengan hak menyetujui).') }}</div>
                                    @else
                                        <div class="og-chain">
                                            <span class="box req">{{ $previewUser->name }}</span>
                                            @foreach($pChain as $i => $row)
                                                <i class="bi bi-chevron-right text-muted"></i>
                                                <span class="box">
                                                    <b>{{ __('Tahap :p1', ['p1' => $i + 1]) }}</b> · {{ $row['user']->name }}
                                                    <span class="opacity-75">({{ $row['user']->jobLevel?->name ?? '—' }}, {{ $reasonLabel[$row['reason']] ?? '' }})</span>
                                                </span>
                                            @endforeach
                                        </div>
                                        @if(count($pChain) < count($pSteps))
                                            <div class="og-muted mt-2">{{ __('Sebagian tahap dilewati karena tidak ada orang lain di atasnya.') }}</div>
                                        @endif
                                    @endif
                                </div>
                            @endforeach
                        @endif
                    </div>
                </div>
            </div>
        @endif
    @endif

    {{-- ===================== IMPORT ===================== --}}
    @if($tab === 'import')
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="og-card p-3 p-md-4">
                    <h6 class="fw-bold mb-2">{{ __('1. Unduh template') }}</h6>
                    <div class="og-muted mb-2">{{ __('Template sudah berisi semua karyawan beserta datanya saat ini. Cukup lengkapi kolom Jabatan, Level, Departemen, dan NIK Atasan, atau tempel hasil export HRIS dengan kolom yang sama.') }}</div>
                    <a href="{{ route('organization.import.template') }}" class="btn btn-outline-primary btn-sm mb-4"><i class="bi bi-download me-1"></i>{{ __('Unduh template Excel') }}</a>

                    <h6 class="fw-bold mb-2">{{ __('2. Unggah file') }}</h6>
                    <form method="POST" action="{{ route('organization.import.preview') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="file" name="file" class="form-control mb-2" accept=".xlsx,.xls,.csv" required>
                        <button class="btn btn-primary btn-sm"><i class="bi bi-eye me-1"></i>{{ __('Periksa dulu') }}</button>
                    </form>
                    <ul class="og-muted mt-3 mb-0 ps-3">
                        <li>{{ __('Karyawan dicocokkan dengan NIK; user harus sudah terdaftar.') }}</li>
                        <li>{{ __('Sel kosong berarti data tidak diubah.') }}</li>
                        <li>{{ __('Level dan departemen yang belum ada dibuat otomatis.') }}</li>
                    </ul>
                </div>

                {{-- CARA PENGISIAN --}}
                <div class="og-card p-3 p-md-4 mt-4">
                    <h6 class="fw-bold mb-2"><i class="bi bi-info-circle me-1 text-primary"></i>{{ __('Cara pengisian kolom') }}</h6>
                    <div class="table-responsive">
                        <table class="table table-sm og-table mb-2">
                            <thead><tr><th>{{ __('Kolom') }}</th><th>{{ __('Isi') }}</th><th>{{ __('Contoh') }}</th></tr></thead>
                            <tbody>
                                <tr><td><b>NIK</b> *</td><td>{{ __('NIK karyawan, sama persis dengan data user. Jangan diubah.') }}</td><td><code>220145</code></td></tr>
                                <tr><td><b>{{ __('Nama') }}</b></td><td>{{ __('Hanya untuk memudahkan membaca; tidak ikut diubah.') }}</td><td>Budi Santoso</td></tr>
                                <tr><td><b>{{ __('Jabatan') }}</b></td><td>{{ __('Nama posisi yang tertulis di SK / kartu nama. Teks bebas, hanya untuk tampilan & dokumen.') }}</td><td>HR Manager, Teknisi AC, Staff Accounting</td></tr>
                                <tr><td><b>{{ __('Level') }}</b></td><td>{{ __('Tingkatan untuk approval. Tulis NAMA level (bukan angka) sesuai tab Level Jabatan. Di Excel bisa dipilih dari daftar.') }}</td><td>{{ $levels->sortByDesc('rank')->pluck('name')->take(4)->implode(', ') ?: 'Staff, Supervisor, Manager' }}</td></tr>
                                <tr><td><b>{{ __('Departemen') }}</b></td><td>{{ __('Nama departemen / bagian. Bila belum ada akan dibuat.') }}</td><td>HR & GA, IT, Finance</td></tr>
                                <tr><td><b>{{ __('NIK Atasan') }}</b></td><td>{{ __('NIK atasan langsung (bukan nama). Kosongkan untuk pimpinan tertinggi.') }}</td><td><code>210033</code></td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="og-muted">
                        <b>{{ __('Bedanya Jabatan dan Level:') }}</b>
                        {{ __('"HR Manager" dan "IT Manager" adalah jabatan berbeda, tetapi levelnya sama-sama "Manager". Aturan approval memakai Level, sehingga cukup ditulis sekali untuk semua departemen.') }}
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="og-card p-3 p-md-4">
                    <h6 class="fw-bold mb-2">{{ __('3. Periksa & terapkan') }}</h6>
                    @if(!$preview)
                        <div class="og-muted">{{ $token ? __('Pratinjau sudah kedaluwarsa. Silakan unggah ulang file.') : __('Hasil pemeriksaan file akan tampil di sini.') }}</div>
                    @else
                        <div class="d-flex flex-wrap gap-3 mb-3">
                            <div><b class="fs-5">{{ $preview['changes'] }}</b> <span class="og-muted">{{ __('karyawan berubah') }}</span></div>
                            <div><b class="fs-5 {{ $preview['errors'] ? 'text-danger' : '' }}">{{ count($preview['errors']) }}</b> <span class="og-muted">{{ __('catatan (kolom yang bermasalah saja yang dilewati)') }}</span></div>
                        </div>
                        @if($preview['new_levels'])
                            <div class="alert alert-info small"><b>{{ __('Level baru:') }}</b> {{ implode(', ', $preview['new_levels']) }}<br>{{ __('Setelah diterapkan, susun urutannya di tab Level Jabatan.') }}</div>
                        @endif
                        @if($preview['new_departments'])
                            <div class="alert alert-info small"><b>{{ __('Departemen baru:') }}</b> {{ implode(', ', $preview['new_departments']) }}</div>
                        @endif
                        @if($preview['errors'])
                            <div class="alert alert-danger small" style="max-height:180px;overflow:auto">
                                @foreach(array_slice($preview['errors'], 0, 100) as $err)
                                    <div>{{ __('Baris :p1', ['p1' => $err['row']]) }}: {{ $err['message'] }}</div>
                                @endforeach
                            </div>
                        @endif
                        @if($preview['rows'])
                            <div class="table-responsive" style="max-height:320px">
                                <table class="table table-sm og-table">
                                    <thead><tr><th>NIK</th><th>{{ __('Nama') }}</th><th>{{ __('Perubahan') }}</th></tr></thead>
                                    <tbody>
                                    @foreach(array_slice($preview['rows'], 0, 300) as $row)
                                        <tr>
                                            <td>{{ $row['nik'] }}</td><td>{{ $row['name'] }}</td>
                                            <td class="og-muted">
                                                @isset($row['changes']['job_title']){{ __('Jabatan') }}: {{ $row['changes']['job_title'] }} · @endisset
                                                @isset($row['changes']['level']){{ __('Level') }}: {{ $row['changes']['level'] }} · @endisset
                                                @isset($row['changes']['department']){{ __('Departemen') }}: {{ $row['changes']['department'] }} · @endisset
                                                @isset($row['superior_name']){{ __('Atasan') }}: {{ $row['superior_name'] }}@endisset
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <form method="POST" action="{{ route('organization.import.apply') }}" class="mt-3">
                                @csrf
                                <input type="hidden" name="token" value="{{ $token }}">
                                <button class="btn btn-success"><i class="bi bi-check2 me-1"></i>{{ __('Terapkan :p1 perubahan', ['p1' => $preview['changes']]) }}</button>
                            </form>
                        @else
                            <div class="og-muted">{{ __('Tidak ada perubahan yang bisa diterapkan.') }}</div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<link href="{{ asset('assets/vendor/select2/select2.min.css') }}" rel="stylesheet">
<style>
    .select2-container .select2-selection--single { height: 38px; border: 1px solid #d9dee3; border-radius: 8px; }
    .select2-container .select2-selection--single .select2-selection__rendered { line-height: 36px; padding-left: 12px; }
    .select2-container .select2-selection--single .select2-selection__arrow { height: 36px; }
    .form-select-sm + .select2-container .select2-selection--single { height: 31px; }
    .form-select-sm + .select2-container .select2-selection--single .select2-selection__rendered { line-height: 29px; font-size: .85rem; }
    .form-select-sm + .select2-container .select2-selection--single .select2-selection__arrow { height: 29px; }
    .select2-dropdown { border-color: #d9dee3; border-radius: 8px; overflow: hidden; }
    .select2-results__option { padding: 7px 12px; font-size: .86rem; }
    .select2-container--open { z-index: 2000; }
</style>
<script src="{{ asset('assets/vendor/select2/select2.min.js') }}"></script>
<script src="{{ asset('assets/vendor/sortable/Sortable.min.js') }}"></script>
<script>
(function () {
    // Urutan level: drag & drop, simpan otomatis (urutan atas = level tertinggi).
    var levelList = document.getElementById('levelList');
    if (levelList && window.Sortable && levelList.querySelector('[data-id]')) {
        var saved = document.getElementById('levelSaved');
        var token = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());
        var renumber = function () {
            var rows = levelList.querySelectorAll('[data-id]');
            rows.forEach(function (r, i) { r.querySelector('.og-rank').textContent = rows.length - i; });
        };
        Sortable.create(levelList, {
            handle: '.og-grip', animation: 150, ghostClass: 'og-ghost', chosenClass: 'og-drag',
            onEnd: function (e) {
                if (e.oldIndex === e.newIndex) return;
                renumber();
                saved.classList.add('d-none');
                var order = Array.prototype.map.call(levelList.querySelectorAll('[data-id]'), function (r) { return r.dataset.id; });
                fetch(levelList.dataset.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ order: order })
                }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                  .then(function (res) {
                      if (!res.ok || !res.j.success) throw new Error(res.j.message || 'error');
                      saved.classList.remove('d-none');
                  })
                  .catch(function (err) {
                      Swal.fire({ icon: 'error', title: @json(__('Urutan gagal disimpan')), text: err.message !== 'error' ? err.message : '' }).then(function () { location.reload(); });
                  });
            }
        });
    }

    // ---------- Pilihan dengan pencarian (autocomplete) ----------
    var $ = window.jQuery;
    var hasSelect2 = !!($ && $.fn && $.fn.select2);
    var searchUrl = @json(route('organization.users.search'));
    var lang = {
        noResults: function () { return @json(__('Tidak ditemukan')); },
        searching: function () { return @json(__('Mencari…')); },
        loadingMore: function () { return @json(__('Memuat…')); },
        inputTooShort: function () { return @json(__('Ketik untuk mencari')); }
    };
    var parentOf = function (el) { var m = el.closest('.modal'); return m ? $(m) : $(document.body); };

    // Pilihan daftar pendek (level, departemen, filter): cari di daftar yang ada.
    var initLocal = function (el) {
        if (!hasSelect2) return;
        $(el).select2({ width: '100%', dropdownParent: parentOf(el), language: lang });
    };
    // Pilihan karyawan: cari ke server (aman untuk ribuan karyawan).
    var initUser = function (el, exclude) {
        if (!hasSelect2) return;
        if ($(el).data('select2')) $(el).select2('destroy');
        $(el).select2({
            width: '100%', allowClear: true, placeholder: @json(__('Ketik nama, NIK, atau jabatan')),
            dropdownParent: parentOf(el), language: lang,
            ajax: {
                url: searchUrl, dataType: 'json', delay: 250, cache: false,
                data: function (p) { return { q: p.term || '', page: p.page || 1, exclude: exclude || '' }; },
                processResults: function (d) { return d; }
            }
        });
    };
    var setUser = function (el, id, text) {
        $(el).empty();
        if (id) $(el).append(new Option(text || ('#' + id), id, true, true));
        $(el).trigger('change');
    };

    document.querySelectorAll('.js-search-local').forEach(function (el) { if (el.id !== 'deptParent') initLocal(el); });
    document.querySelectorAll('.js-user-search').forEach(function (el) {
        initUser(el, '');
        if (el.dataset.autosubmit && hasSelect2) {
            $(el).on('select2:select select2:clear', function () { el.form.submit(); });
        }
    });

    // Ubah data karyawan
    var modalEl = document.getElementById('memberModal');
    if (modalEl) {
        var form = document.getElementById('memberForm');
        var modal = new bootstrap.Modal(modalEl);
        var supSel = form.querySelector('[name=superior_id]');
        document.querySelectorAll('.js-edit-member').forEach(function (b) {
            b.addEventListener('click', function () {
                form.action = b.dataset.action;
                document.getElementById('memberName').textContent = b.dataset.name;
                form.querySelector('[name=job_title]').value = b.dataset.title || '';
                $(form.querySelector('[name=job_level_id]')).val(b.dataset.level || '').trigger('change');
                $(form.querySelector('[name=department_id]')).val(b.dataset.department || '').trigger('change');
                // Karyawan ini & bawahannya tidak muncul di pilihan atasan.
                initUser(supSel, b.dataset.id);
                setUser(supSel, b.dataset.superior, b.dataset.superiorName);
                modal.show();
            });
        });
    }

    // Ubah departemen (formulir samping dipakai ulang)
    var deptForm = document.getElementById('deptForm');
    if (deptForm) {
        var title = document.getElementById('deptTitle');
        var reset = document.getElementById('deptReset');
        var parentSel = document.getElementById('deptParent');
        var headSel = deptForm.querySelector('[name=head_user_id]');
        var allDepts = JSON.parse(parentSel.dataset.options || '[]');
        // Pilihan induk tanpa departemen itu sendiri & sub-departemennya.
        var fillParents = function (exclude, selected) {
            if (hasSelect2 && $(parentSel).data('select2')) $(parentSel).select2('destroy');
            parentSel.innerHTML = '';
            parentSel.appendChild(new Option('—', ''));
            allDepts.forEach(function (d) {
                if (exclude.indexOf(d.id) === -1) parentSel.appendChild(new Option(d.text, d.id, false, String(d.id) === String(selected || '')));
            });
            initLocal(parentSel);
        };
        fillParents([], '');

        document.querySelectorAll('.js-edit-dept').forEach(function (b) {
            b.addEventListener('click', function () {
                deptForm.action = b.dataset.action;
                deptForm.querySelector('[name=name]').value = b.dataset.name || '';
                deptForm.querySelector('[name=code]').value = b.dataset.code || '';
                fillParents(JSON.parse(b.dataset.exclude || '[]'), b.dataset.parent);
                setUser(headSel, b.dataset.head, b.dataset.headName);
                title.textContent = title.dataset.edit;
                reset.classList.remove('d-none');
                deptForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        });
        reset.addEventListener('click', function () {
            deptForm.reset();
            deptForm.action = deptForm.dataset.store;
            fillParents([], '');
            setUser(headSel, '', '');
            title.textContent = title.dataset.add;
            reset.classList.add('d-none');
        });
    }

    // Tahap approval (satu daftar per proses)
    var max = {{ \App\Http\Controllers\Dashboard\OrganizationController::MAX_STEPS }};
    document.querySelectorAll('.js-step-list').forEach(function (list) {
        var form = list.closest('form');
        var addBtn = form.querySelector('.js-add-step');
        var renumber = function () {
            list.querySelectorAll('.js-step').forEach(function (st, i) { st.querySelector('.js-no').textContent = i + 1; });
            addBtn.disabled = list.children.length >= max;
        };
        addBtn.addEventListener('click', function () {
            if (list.children.length >= max) return;
            var clone = list.lastElementChild.cloneNode(true);
            clone.querySelector('select').value = '';
            list.appendChild(clone);
            renumber();
        });
        list.addEventListener('click', function (e) {
            var btn = e.target.closest('.js-remove');
            if (!btn) return;
            var step = btn.closest('.js-step');
            if (list.children.length > 1) { step.remove(); } else { step.querySelector('select').value = ''; }
            renumber();
        });
        renumber();
    });
})();
</script>
@endpush
