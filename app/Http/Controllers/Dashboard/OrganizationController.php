<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Department;
use App\Models\JobLevel;
use App\Models\User;
use App\Services\Approval\ApprovalChain;
use App\Services\Organization\OrganizationImport;
use App\Support\PlanFeatures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Struktur organisasi (fitur paket org_structure): level jabatan, departemen,
 * posisi karyawan (jabatan, level, departemen, atasan), aturan approval berjenjang,
 * dan import struktur dari Excel.
 */
class OrganizationController extends Controller
{
    public const TABS = ['members', 'levels', 'departments', 'rules', 'import'];
    public const MAX_STEPS = 5;

    /** Proses yang bisa memakai approval berjenjang (kunci di companies.approval_flows). */
    public const PROCESSES = [
        'disposal' => ['Penghapusan aset', 'Penghapusan aset wajib disetujui'],
        'asset_request' => ['Permintaan aset', 'Aset baru wajib diajukan & disetujui'],
    ];

    public function __construct(protected ApprovalChain $chain, protected OrganizationImport $import)
    {
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'members';
        $companyId = $this->companyId();
        $company = Company::query()->findOrFail($companyId);

        $levels = JobLevel::query()->where('company_id', $companyId)->withCount('users')->orderBy('rank')->get();
        $departments = Department::query()->where('company_id', $companyId)
            ->with(['head:id,name', 'parent:id,name'])->withCount('users')->orderBy('name')->get();
        $data = compact('tab', 'company', 'levels', 'departments');
        $data['chainOn'] = PlanFeatures::has($companyId, PlanFeatures::APPROVAL_CHAIN);
        $data['templates'] = JobLevel::TEMPLATES;

        // Multi-PT: admin PT hanya mengelola karyawan di cabang PT-nya (atasan tetap bisa lintas PT).
        $base = \App\Support\BranchAccess::scopeUsers(User::query()->where('company_id', $companyId));
        $data['stats'] = [
            'users' => (clone $base)->count(),
            'no_level' => (clone $base)->whereNull('job_level_id')->count(),
            'no_superior' => (clone $base)->whereNull('superior_id')->count(),
            'no_department' => (clone $base)->whereNull('department_id')->count(),
        ];

        if ($tab === 'members') {
            $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);
            $filter = (string) $request->query('filter', '');
            $data['q'] = $q;
            $data['filter'] = $filter;
            $data['members'] = \App\Support\BranchAccess::scopeUsers(User::query()->where('company_id', $companyId))
                ->with(['jobLevel:id,name,rank', 'department:id,name', 'superior:id,name', 'role:id,role_name'])
                ->when($q !== '', function ($query) use ($q) {
                    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
                    $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('nik', 'like', $like)->orWhere('job_title', 'like', $like));
                })
                ->when($filter === 'no_level', fn ($query) => $query->whereNull('job_level_id'))
                ->when($filter === 'no_superior', fn ($query) => $query->whereNull('superior_id'))
                ->when($filter === 'no_department', fn ($query) => $query->whereNull('department_id'))
                ->when(ctype_digit($filter), fn ($query) => $query->where('department_id', (int) $filter))
                ->orderBy('name')
                ->paginate(25)
                ->withQueryString();
        }

        if ($tab === 'rules') {
            $data['processes'] = self::PROCESSES;
            $data['flowSteps'] = collect(array_keys(self::PROCESSES))->mapWithKeys(fn ($p) => [$p => $company->approvalSteps($p)])->all();
            $data['switches'] = ['disposal' => $company->requiresDisposalApproval(), 'asset_request' => $company->requiresAssetApproval()];
            $previewId = (int) $request->query('preview_user', 0);
            $data['previewUser'] = $previewId ? User::query()->where('company_id', $companyId)->with('jobLevel', 'superior')->find($previewId) : null;
            // Pratinjau untuk semua proses sekaligus (penghapusan & permintaan aset).
            $data['previewChains'] = $data['previewUser']
                ? collect($data['flowSteps'])->map(fn ($steps) => $steps ? $this->chain->resolve($data['previewUser'], $steps) : [])->all()
                : [];
        }

        if ($tab === 'import') {
            $token = (string) $request->query('token', '');
            $data['token'] = $token;
            $data['preview'] = $token !== '' ? Cache::get($this->importKey($token)) : null;
        }

        return view('dashboard.organization.index', $data);
    }

    /*
    |--------------------------------------------------------------------------
    | LEVEL JABATAN
    |--------------------------------------------------------------------------
    */

    public function storeLevel(Request $request): RedirectResponse
    {
        $companyId = $this->companyId();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('job_levels', 'name')->where('company_id', $companyId)],
        ], ['name.unique' => __('Level dengan nama ini sudah ada.')]);

        JobLevel::create([
            'company_id' => $companyId,
            'name' => trim($data['name']),
            'rank' => (int) JobLevel::query()->where('company_id', $companyId)->max('rank') + 1,
        ]);

        return $this->back('levels', __('Level ditambahkan di urutan teratas. Geser bila perlu.'));
    }

    public function applyTemplate(Request $request): RedirectResponse
    {
        $companyId = $this->companyId();
        $key = (string) $request->validate(['template' => ['required', Rule::in(array_keys(JobLevel::TEMPLATES))]])['template'];

        if (JobLevel::query()->where('company_id', $companyId)->exists()) {
            return $this->back('levels', null, __('Template hanya bisa dipakai saat daftar level masih kosong.'));
        }

        DB::transaction(function () use ($companyId, $key) {
            foreach (JobLevel::TEMPLATES[$key] as $i => $name) {
                JobLevel::create(['company_id' => $companyId, 'name' => $name, 'rank' => $i + 1]);
            }
        });

        return $this->back('levels', __('Template level dipasang. Silakan ubah nama atau urutannya sesuai perusahaan Anda.'));
    }

    public function updateLevel(Request $request, int $level): RedirectResponse
    {
        $companyId = $this->companyId();
        $model = JobLevel::query()->where('company_id', $companyId)->findOrFail($level);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('job_levels', 'name')->where('company_id', $companyId)->ignore($model->id)],
        ], ['name.unique' => __('Level dengan nama ini sudah ada.')]);

        $model->update(['name' => trim($data['name'])]);

        return $this->back('levels', __('Nama level disimpan.'));
    }

    /** Geser naik / turun satu posisi. */
    public function moveLevel(Request $request, int $level): RedirectResponse
    {
        $companyId = $this->companyId();
        $dir = $request->input('dir') === 'up' ? 'up' : 'down';

        DB::transaction(function () use ($companyId, $level, $dir) {
            $levels = JobLevel::query()->where('company_id', $companyId)->orderBy('rank')->orderBy('id')->lockForUpdate()->get()->values();
            $pos = $levels->search(fn ($l) => (int) $l->id === $level);
            if ($pos === false) {
                abort(404);
            }
            $swap = $dir === 'up' ? $pos + 1 : $pos - 1;
            if ($swap < 0 || $swap >= $levels->count()) {
                return;
            }

            $ordered = $levels->all();
            [$ordered[$pos], $ordered[$swap]] = [$ordered[$swap], $ordered[$pos]];
            foreach ($ordered as $i => $l) {
                if ((int) $l->rank !== $i + 1) {
                    $l->update(['rank' => $i + 1]);
                }
            }
        });

        return $this->back('levels');
    }

    /** Simpan urutan hasil drag & drop. `order` = id level dari yang TERTINGGI ke terendah. */
    public function reorderLevels(Request $request): \Illuminate\Http\JsonResponse
    {
        $companyId = $this->companyId();
        $order = array_values(array_unique(array_map('intval', (array) $request->input('order', []))));

        $ids = JobLevel::query()->where('company_id', $companyId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        sort($ids);
        $check = $order;
        sort($check);

        if ($check !== $ids) {
            return response()->json(['success' => false, 'message' => __('Daftar level berubah. Muat ulang halaman lalu coba lagi.')], 422);
        }

        DB::transaction(function () use ($companyId, $order) {
            $total = count($order);
            $levels = JobLevel::query()->where('company_id', $companyId)->lockForUpdate()->get()->keyBy('id');
            foreach ($order as $i => $id) {
                $rank = $total - $i;
                if ((int) $levels[$id]->rank !== $rank) {
                    $levels[$id]->update(['rank' => $rank]);
                }
            }
        });

        return response()->json(['success' => true]);
    }

    public function destroyLevel(int $level): RedirectResponse
    {
        $companyId = $this->companyId();
        $model = JobLevel::query()->where('company_id', $companyId)->withCount('users')->findOrFail($level);

        if ($model->users_count > 0) {
            return $this->back('levels', null, __('Level ":p1" masih dipakai :p2 karyawan. Pindahkan dulu karyawannya.', ['p1' => $model->name, 'p2' => $model->users_count]));
        }

        $company = Company::query()->findOrFail($companyId);
        foreach (array_keys((array) $company->approval_flows) as $process) {
            if (in_array((int) $model->id, $company->approvalSteps($process), true)) {
                return $this->back('levels', null, __('Level ":p1" dipakai di aturan approval. Ubah aturannya dulu.', ['p1' => $model->name]));
            }
        }

        DB::transaction(function () use ($model, $companyId) {
            $model->delete();
            foreach (JobLevel::query()->where('company_id', $companyId)->orderBy('rank')->orderBy('id')->get()->values() as $i => $l) {
                if ((int) $l->rank !== $i + 1) {
                    $l->update(['rank' => $i + 1]);
                }
            }
        });

        return $this->back('levels', __('Level dihapus.'));
    }

    /*
    |--------------------------------------------------------------------------
    | DEPARTEMEN
    |--------------------------------------------------------------------------
    */

    public function storeDepartment(Request $request): RedirectResponse
    {
        $companyId = $this->companyId();
        $data = $this->validateDepartment($request, $companyId);
        Department::create($data + ['company_id' => $companyId]);

        return $this->back('departments', __('Departemen ditambahkan.'));
    }

    public function updateDepartment(Request $request, int $department): RedirectResponse
    {
        $companyId = $this->companyId();
        $model = Department::query()->where('company_id', $companyId)->findOrFail($department);
        $data = $this->validateDepartment($request, $companyId, $model);

        // Induk tidak boleh dirinya sendiri / turunannya.
        $parent = $data['parent_id'] ?? null;
        $guard = 0;
        while ($parent && $guard++ < 100) {
            if ((int) $parent === (int) $model->id) {
                return $this->back('departments', null, __('Induk departemen tidak boleh dirinya sendiri atau sub-departemennya.'));
            }
            $parent = Department::query()->whereKey($parent)->value('parent_id');
        }

        $model->update($data);

        return $this->back('departments', __('Departemen disimpan.'));
    }

    public function destroyDepartment(int $department): RedirectResponse
    {
        $model = Department::query()->where('company_id', $this->companyId())->withCount('users')->findOrFail($department);

        if ($model->users_count > 0) {
            return $this->back('departments', null, __('Departemen ":p1" masih punya :p2 karyawan. Pindahkan dulu karyawannya.', ['p1' => $model->name, 'p2' => $model->users_count]));
        }

        $model->delete();

        return $this->back('departments', __('Departemen dihapus.'));
    }

    protected function validateDepartment(Request $request, int $companyId, ?Department $model = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('departments', 'name')->where('company_id', $companyId)->ignore($model?->id)],
            'code' => ['nullable', 'string', 'max:30'],
            'parent_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('company_id', $companyId)],
            'head_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $companyId)],
        ], ['name.unique' => __('Departemen dengan nama ini sudah ada.')]);

        return [
            'name' => trim($data['name']),
            'code' => isset($data['code']) ? trim($data['code']) : null,
            'parent_id' => $data['parent_id'] ?? null,
            'head_user_id' => $data['head_user_id'] ?? null,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | KARYAWAN
    |--------------------------------------------------------------------------
    */

    public function updateMember(Request $request, int $user): RedirectResponse
    {
        $companyId = $this->companyId();
        $member = \App\Support\BranchAccess::scopeUsers(User::query()->where('company_id', $companyId))->findOrFail($user);

        $data = $request->validate([
            'job_title' => ['nullable', 'string', 'max:100'],
            'job_level_id' => ['nullable', 'integer', Rule::exists('job_levels', 'id')->where('company_id', $companyId)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('company_id', $companyId)],
            'superior_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $companyId)],
        ]);

        $superior = $data['superior_id'] ?? null;
        if ($superior) {
            // Atasan tidak boleh diri sendiri atau bawahannya (rantai berputar).
            $cur = (int) $superior;
            $guard = 0;
            while ($cur && $guard++ < 200) {
                if ($cur === (int) $member->id) {
                    return back()->with('error', __('Atasan tidak boleh diri sendiri atau bawahan dari karyawan ini.'));
                }
                $cur = (int) User::query()->whereKey($cur)->value('superior_id');
            }
        }

        $member->fill([
            'job_title' => isset($data['job_title']) ? trim($data['job_title']) : null,
            'job_level_id' => $data['job_level_id'] ?? null,
            'department_id' => $data['department_id'] ?? null,
            'superior_id' => $superior,
        ])->save();

        return back()->with('success', __('Data :p1 disimpan.', ['p1' => $member->name]));
    }

    /**
     * Pencarian karyawan untuk pilihan autocomplete (select2).
     * `exclude` = id karyawan yang sedang diedit: dirinya & seluruh bawahannya tidak ditampilkan
     * (tidak boleh menjadi atasannya sendiri).
     */
    public function searchUsers(Request $request): \Illuminate\Http\JsonResponse
    {
        $companyId = $this->companyId();
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $page = max(1, (int) $request->query('page', 1));
        $exclude = (int) $request->query('exclude', 0);

        $hidden = [];
        if ($exclude) {
            // Kumpulkan bawahan langsung & tidak langsung.
            $children = User::query()->where('company_id', $companyId)->whereNotNull('superior_id')
                ->pluck('superior_id', 'id')->groupBy(fn ($sup) => (int) $sup, true)->map(fn ($c) => $c->keys()->all());
            $stack = [$exclude];
            while ($stack && count($hidden) < 100000) {
                $id = array_pop($stack);
                if (isset($hidden[$id])) {
                    continue;
                }
                $hidden[$id] = true;
                foreach ($children[$id] ?? [] as $child) {
                    $stack[] = (int) $child;
                }
            }
        }

        $perPage = 20;
        $rows = User::query()->where('company_id', $companyId)->where('status', 1)
            ->with('jobLevel:id,name')
            ->when($hidden, fn ($query) => $query->whereNotIn('id', array_keys($hidden)))
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
                $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('nik', 'like', $like)->orWhere('job_title', 'like', $like));
            })
            ->orderBy('name')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage + 1)
            ->get(['id', 'name', 'nik', 'job_title', 'job_level_id']);

        return response()->json([
            'results' => $rows->take($perPage)->map(fn (User $u) => [
                'id' => $u->id,
                'text' => $u->name . ($u->job_title ? ' · ' . $u->job_title : '') . ($u->jobLevel ? ' (' . $u->jobLevel->name . ')' : '') . ($u->nik ? ' — ' . $u->nik : ''),
            ])->values(),
            'pagination' => ['more' => $rows->count() > $perPage],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | ATURAN APPROVAL
    |--------------------------------------------------------------------------
    */

    public function updateRules(Request $request): RedirectResponse
    {
        $companyId = $this->companyId();

        if (!PlanFeatures::has($companyId, PlanFeatures::APPROVAL_CHAIN)) {
            return $this->back('rules', null, __('Approval berjenjang belum termasuk paket perusahaan Anda.'));
        }

        $data = $request->validate([
            'process' => ['nullable', Rule::in(array_keys(self::PROCESSES))],
            'disposal_steps' => ['nullable', 'array', 'max:' . self::MAX_STEPS],
            'disposal_steps.*' => ['nullable', 'integer', Rule::exists('job_levels', 'id')->where('company_id', $companyId)],
        ]);

        $process = $data['process'] ?? 'disposal';
        $steps = array_values(array_filter(array_map('intval', (array) ($data['disposal_steps'] ?? []))));

        // Tahap berikutnya tidak boleh lebih rendah dari tahap sebelumnya.
        $ranks = JobLevel::query()->where('company_id', $companyId)->pluck('rank', 'id');
        for ($i = 1; $i < count($steps); $i++) {
            if (($ranks[$steps[$i]] ?? 0) < ($ranks[$steps[$i - 1]] ?? 0)) {
                return $this->back('rules', null, __('Minimal level tiap tahap harus sama atau lebih tinggi dari tahap sebelumnya.'));
            }
        }

        $company = Company::query()->findOrFail($companyId);
        $flows = (array) $company->approval_flows;
        $flows[$process] = ['steps' => $steps];
        $company->approval_flows = $flows;
        $company->save();

        return $this->back('rules', $steps
            ? __('Aturan approval disimpan.')
            : __('Approval berjenjang dimatikan untuk proses ini; kembali memakai approval biasa.'));
    }

    /*
    |--------------------------------------------------------------------------
    | IMPORT EXCEL
    |--------------------------------------------------------------------------
    */

    public function template(): StreamedResponse
    {
        $book = $this->import->template($this->companyId());

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, 'struktur-organisasi.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function previewImport(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120']], [
            'file.required' => __('Pilih file Excel terlebih dahulu.'),
            'file.mimes' => __('Format file harus .xlsx, .xls, atau .csv.'),
        ]);

        try {
            $preview = $this->import->preview($this->companyId(), $request->file('file'));
        } catch (\Throwable $e) {
            report($e);

            return $this->back('import', null, __('File tidak bisa dibaca. Pastikan memakai template yang disediakan.'));
        }

        $token = Str::random(32);
        Cache::put($this->importKey($token), $preview, now()->addMinutes(30));

        return redirect()->route('organization.index', ['tab' => 'import', 'token' => $token]);
    }

    public function applyImport(Request $request): RedirectResponse
    {
        $token = (string) $request->input('token');
        $preview = Cache::pull($this->importKey($token));

        if (!$preview) {
            return $this->back('import', null, __('Pratinjau sudah kedaluwarsa. Silakan unggah ulang file.'));
        }

        $count = $this->import->apply($this->companyId(), $preview);

        return redirect()->route('organization.index', ['tab' => 'members'])
            ->with('success', __(':p1 karyawan diperbarui dari file.', ['p1' => $count]));
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER
    |--------------------------------------------------------------------------
    */

    protected function companyId(): int
    {
        return (int) Auth::user()->company_id;
    }

    protected function importKey(string $token): string
    {
        return 'org-import:' . $this->companyId() . ':' . Auth::id() . ':' . preg_replace('/[^A-Za-z0-9]/', '', $token);
    }

    protected function back(string $tab, ?string $success = null, ?string $error = null): RedirectResponse
    {
        $redirect = redirect()->route('organization.index', ['tab' => $tab]);

        if ($success) {
            $redirect->with('success', $success);
        }
        if ($error) {
            $redirect->with('error', $error);
        }

        return $redirect;
    }
}
