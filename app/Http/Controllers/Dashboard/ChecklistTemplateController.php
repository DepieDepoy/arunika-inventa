<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use App\Models\SubCategory;
use App\Services\Maintenance\ChecklistService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Template checklist maintenance (fitur paket maintenance_checklist).
 * Dibuat admin/koordinator; teknisi hanya mengisi saat menyelesaikan maintenance.
 */
class ChecklistTemplateController extends Controller
{
    public function __construct(protected ChecklistService $service)
    {
    }

    public function index(): View
    {
        $companyId = $this->companyId();

        return view('dashboard.maintenance.checklists.index', [
            'templates' => ChecklistTemplate::query()->where('company_id', $companyId)
                ->withCount(['items', 'results'])
                ->with(['targets.category:id,category_name', 'targets.subCategory:id,sub_category_name'])
                ->orderByDesc('is_active')->orderBy('name')->get(),
            'starters' => ChecklistService::STARTERS,
        ]);
    }

    public function create(): View
    {
        return $this->form(new ChecklistTemplate(['is_active' => true]));
    }

    public function edit(int $template): View
    {
        return $this->form($this->find($template)->load('items', 'targets'));
    }

    public function store(Request $request): RedirectResponse
    {
        $template = DB::transaction(function () use ($request) {
            $template = ChecklistTemplate::create(['company_id' => $this->companyId(), 'created_by' => Auth::id()] + $this->validated($request));
            $this->syncDetails($template, $request);

            return $template;
        });

        return redirect()->route('checklists.index')->with('success', __('Template ":p1" disimpan.', ['p1' => $template->name]));
    }

    public function update(Request $request, int $template): RedirectResponse
    {
        $model = $this->find($template);

        DB::transaction(function () use ($model, $request) {
            $model->update($this->validated($request, $model));
            $this->syncDetails($model, $request);
        });

        return redirect()->route('checklists.index')->with('success', __('Template ":p1" disimpan. Riwayat maintenance lama tidak berubah.', ['p1' => $model->name]));
    }

    public function destroy(int $template): RedirectResponse
    {
        $model = $this->find($template);

        if ($model->results()->exists()) {
            $model->update(['is_active' => false]);

            return back()->with('success', __('Template sudah pernah dipakai, jadi dinonaktifkan (riwayat tetap tersimpan).'));
        }

        $model->delete();

        return back()->with('success', __('Template dihapus.'));
    }

    public function installStarter(Request $request): RedirectResponse
    {
        $key = (string) $request->validate(['starter' => ['required', Rule::in(array_keys(ChecklistService::STARTERS))]])['starter'];
        $template = $this->service->installStarter($this->companyId(), $key, Auth::id());

        return redirect()->route('checklists.edit', $template->id)
            ->with('success', __('Contoh ":p1" dipasang. Pilih kategori / subkategori asetnya lalu simpan.', ['p1' => $template->name]));
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER
    |--------------------------------------------------------------------------
    */

    protected function form(ChecklistTemplate $template): View
    {
        $companyId = $this->companyId();

        return view('dashboard.maintenance.checklists.form', [
            'template' => $template,
            'categories' => Category::query()->where('company_id', $companyId)->where('status', 1)->orderBy('category_name')->get(['id', 'category_name']),
            'subCategories' => SubCategory::query()->where('company_id', $companyId)->where('status', 1)->with('category:id,category_name')->orderBy('sub_category_name')->get(['id', 'category_id', 'sub_category_name']),
            'types' => ChecklistTemplateItem::TYPES,
        ]);
    }

    protected function validated(Request $request, ?ChecklistTemplate $model = null): array
    {
        $companyId = $this->companyId();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', Rule::exists('categories', 'id')->where('company_id', $companyId)],
            'sub_category_ids' => ['nullable', 'array'],
            'sub_category_ids.*' => ['integer', Rule::exists('sub_categories', 'id')->where('company_id', $companyId)],
            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*.label' => ['required', 'string', 'max:200'],
            'items.*.type' => ['required', Rule::in(array_keys(ChecklistTemplateItem::TYPES))],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.min_value' => ['nullable', 'numeric'],
            'items.*.max_value' => ['nullable', 'numeric'],
            'items.*.help' => ['nullable', 'string', 'max:255'],
        ], [
            'name.required' => __('Nama template wajib diisi.'),
            'items.required' => __('Tambahkan minimal satu butir checklist.'),
            'items.*.label.required' => __('Setiap butir wajib punya nama.'),
        ]);

        return [
            'name' => trim($data['name']),
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];
    }

    protected function syncDetails(ChecklistTemplate $template, Request $request): void
    {
        // Hasil maintenance menyimpan salinan butir, jadi butir boleh diganti seluruhnya.
        $template->items()->delete();
        foreach (array_values((array) $request->input('items', [])) as $i => $item) {
            $isNumber = ($item['type'] ?? '') === 'number';
            $template->items()->create([
                'sort_order' => $i + 1,
                'label' => trim((string) $item['label']),
                'type' => $item['type'],
                'unit' => $isNumber ? (trim((string) ($item['unit'] ?? '')) ?: null) : null,
                'min_value' => $isNumber && ($item['min_value'] ?? '') !== '' ? (float) $item['min_value'] : null,
                'max_value' => $isNumber && ($item['max_value'] ?? '') !== '' ? (float) $item['max_value'] : null,
                'required' => !empty($item['required']),
                'help' => trim((string) ($item['help'] ?? '')) ?: null,
            ]);
        }

        $template->targets()->delete();
        foreach (array_unique(array_map('intval', (array) $request->input('category_ids', []))) as $id) {
            $template->targets()->create(['category_id' => $id]);
        }
        $subs = SubCategory::query()->where('company_id', $template->company_id)
            ->whereIn('id', array_map('intval', (array) $request->input('sub_category_ids', [])))->get(['id', 'category_id']);
        foreach ($subs as $sub) {
            $template->targets()->create(['category_id' => $sub->category_id, 'sub_category_id' => $sub->id]);
        }
    }

    protected function find(int $id): ChecklistTemplate
    {
        return ChecklistTemplate::query()->where('company_id', $this->companyId())->findOrFail($id);
    }

    protected function companyId(): int
    {
        return (int) Auth::user()->company_id;
    }
}
