<?php

namespace App\Http\Controllers\Dashboard;


use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Models\AssetDocument;
use App\Models\Category;
use App\Models\SubCategory;
use App\Models\Vendor;
use App\Models\User;
use App\Models\Maintenance;
use App\Models\ImportHistory;
use App\Models\AssetAssignment;

use App\Helpers\CodeHelper;
use App\Helpers\PlanLimitHelper;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

use Yajra\DataTables\Facades\DataTables;
use Carbon\Carbon;

use App\Exports\AssetImportTemplateExport;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\ExcelPreviewService;
use App\Jobs\ProcessAssetImport;
use App\Services\CompanyStorage;

Carbon::setLocale('id');

class AssetController extends Controller
{
    /**
     * Display Asset page
     */
    public function index()
    {
        $companyId = Auth::user()->company_id;

        $categories = Category::where('company_id', $companyId)
            ->where('status', 1)
            ->orderBy('category_name')
            ->get();

        $subCategories = SubCategory::where('company_id', $companyId)
            ->where('status', 1)
            ->orderBy('sub_category_name')
            ->get();

        $vendors = Vendor::where('company_id', $companyId)
            ->where('status', 1)
            ->orderBy('vendor_name')
            ->get();

        $users = User::where('company_id', $companyId)
            ->where('status', 1)
            ->orderBy('name')
            ->get();

        // Di-cache & segar otomatis saat aset berubah (ringan walau jutaan aset).
        $stats = (object) \App\Services\Asset\AssetStats::remember((int) $companyId, 'list-stats', fn () => (array) Asset::query()
            ->where('company_id', $companyId)
            ->toBase()
            ->whereNull('deleted_at')
            ->selectRaw('SUM(status <> ' . Asset::STATUS_DISPOSED . ') AS total')
            ->selectRaw('SUM(status = 1) AS active')
            ->selectRaw('SUM(status <> ' . Asset::STATUS_DISPOSED . ' AND responsible_user_id IS NOT NULL) AS assigned')
            ->selectRaw('COALESCE(SUM(CASE WHEN status <> ' . Asset::STATUS_DISPOSED . ' THEN purchase_price END), 0) AS value')
            ->selectRaw('SUM(status = ' . Asset::STATUS_DISPOSED . ') AS disposed')
            ->first());

        // Filter cabang hanya untuk user kantor pusat & perusahaan multi-cabang.
        $branches = \App\Support\BranchAccess::hasMultiple((int) $companyId) && !\App\Support\BranchAccess::fixedBranchId()
            ? \App\Support\BranchAccess::options((int) $companyId, null, false)
            : collect();

        return view('dashboard.asset.index', compact(
            'categories',
            'subCategories',
            'vendors',
            'users',
            'stats',
            'branches'
        ));
    }


    /**
     * Create Asset
     */
    public function create()
    {
        $companyId = Auth::user()->company_id;

        $categories = Category::where('company_id', $companyId)
            ->where('status', 1)
            ->orderBy('category_name')
            ->get();

        $subCategories = SubCategory::where('company_id', $companyId)
            ->where('status', 1)
            ->orderBy('sub_category_name')
            ->get();

        $vendors = Vendor::where('company_id', $companyId)
            ->where('status', 1)
            ->orderBy('vendor_name')
            ->get();

        // Penanggung jawab dimuat lewat AJAX per cabang (responsibleOptions).

        // Pilihan cabang hanya tampil bila perusahaan punya > 1 cabang.
        $branches = \App\Support\BranchAccess::hasMultiple((int) $companyId)
            ? \App\Support\BranchAccess::options((int) $companyId, Auth::user())
            : collect();

        // Cabang awal (form lokasi mengikuti cabang ini).
        $defaultBranchId = \App\Support\BranchAccess::defaultBranchId((int) $companyId);

        // Approval aset (opsional): catat dari permintaan yang sudah disetujui, atau input langsung + alasan.
        $company = \App\Models\Company::query()->find($companyId);
        $assetApprovalOn = (bool) $company?->requiresAssetApproval();
        $fromRequest = request()->filled('request')
            ? \App\Models\AssetRequest::query()->where('company_id', $companyId)->find((int) request('request'))
            : null;
        $fromRequest = $fromRequest && $fromRequest->isOpenForFulfillment() ? $fromRequest : null;
        $canDirect = Auth::user()->hasPermission('asset.create_direct');
        $directMax = $company?->asset_direct_max_price;

        // Tanpa hak input langsung & tanpa batas nilai: arahkan ke Permintaan Aset.
        if ($assetApprovalOn && !$fromRequest && !$canDirect && $directMax === null) {
            return Auth::user()->hasPermission('asset.request')
                ? redirect()->route('asset-requests.create')->with('info', __('Perusahaan Anda mewajibkan aset baru diajukan dulu. Silakan buat Permintaan Aset.'))
                : redirect()->route('asset-requests.index')->with('error', __('Perusahaan Anda mewajibkan aset baru diajukan dulu. Silakan buat Permintaan Aset.'));
        }

        $directReasons = \App\Services\Asset\AssetRequestService::DIRECT_REASONS;

        return view('dashboard.asset.create', compact(
            'categories',
            'subCategories',
            'vendors',
            'branches',
            'defaultBranchId',
            'assetApprovalOn',
            'fromRequest',
            'canDirect',
            'directMax',
            'directReasons'
        ));
    }


    /**
     * Pilihan penanggung jawab untuk form aset (Select2 AJAX).
     * Hanya user aktif di cabang aset (sama dengan validasi store/update),
     * dicari & dipaging di database agar ringan walau user ribuan.
     *
     * Query: branch_id (opsional, default cabang awal), q, page.
     */
    public function responsibleOptions(Request $request): JsonResponse
    {
        $companyId = (int) Auth::user()->company_id;

        $branchId = \App\Support\BranchAccess::find($companyId, $request->query('branch_id'))?->id
            ?? \App\Support\BranchAccess::defaultBranchId($companyId);

        $search = trim((string) $request->query('q', ''));
        $perPage = 20;

        $users = User::query()
            ->where('company_id', $companyId)
            ->where('status', 1)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('nik', 'like', $like));
            })
            ->orderBy('name')
            ->orderBy('id')
            ->simplePaginate($perPage, ['id', 'name', 'email', 'nik']);

        return response()->json([
            'results' => collect($users->items())->map(fn (User $u) => [
                'id' => $u->id,
                'text' => $u->name . ($u->nik ? ' · ' . $u->nik : ''),
            ])->values(),
            'pagination' => ['more' => $users->hasMorePages()],
        ]);
    }


    /**
     * DataTables
     */
    public function data(Request $request)
    {
        $companyId = Auth::user()->company_id;

        $query = Asset::query()
            ->where('company_id', $companyId)
            ->with([
                'category',
                'subCategory',
                'vendor',
                'responsibleUser',
                'branch',
            ]);

        // Filter cabang (user cabang sudah otomatis tersaring BranchScope).
        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->branch_id);
        }

        /*
        |--------------------------------------------------------------------------
        | SEARCH
        |--------------------------------------------------------------------------
        */

        if ($request->filled('search_asset')) {

            // Pencarian ber-index (kode / awal kata nama, merek, nomor seri).
            \App\Services\Asset\AssetSearch::apply($query, (int) $companyId, (string) $request->search_asset);
        }


        /*
        |--------------------------------------------------------------------------
        | CATEGORY
        |--------------------------------------------------------------------------
        */

        if ($request->filled('category_id')) {

            $query->where(
                'category_id',
                $request->category_id
            );
        }


        /*
        |--------------------------------------------------------------------------
        | SUB CATEGORY
        |--------------------------------------------------------------------------
        */

        if ($request->filled('sub_category_id')) {

            $query->where(
                'sub_category_id',
                $request->sub_category_id
            );
        }


        /*
        |--------------------------------------------------------------------------
        | VENDOR
        |--------------------------------------------------------------------------
        */

        if ($request->filled('vendor_id')) {

            $query->where(
                'vendor_id',
                $request->vendor_id
            );
        }


        /*
        |--------------------------------------------------------------------------
        | STATUS
        |--------------------------------------------------------------------------
        */

        if (
            $request->filled('status') &&
            $request->status !== ''
        ) {

            $query->where(
                'status',
                $request->status
            );
        } else {
            // Aset dihapuskan hanya tampil bila dipilih di filter status.
            $query->inService();
        }


        /*
        |--------------------------------------------------------------------------
        | CREATED DATE FROM
        |--------------------------------------------------------------------------
        */

        if ($request->filled('created_from')) {

            $query->whereDate(
                'created_at',
                '>=',
                $request->created_from
            );
        }


        /*
        |--------------------------------------------------------------------------
        | CREATED DATE TO
        |--------------------------------------------------------------------------
        */

        if ($request->filled('created_to')) {

            $query->whereDate(
                'created_at',
                '<=',
                $request->created_to
            );
        }


        /*
        |--------------------------------------------------------------------------
        | DATATABLE
        |--------------------------------------------------------------------------
        */

        $canEdit = Auth::user()->hasPermission('asset.edit');
        $canDelete = Auth::user()->hasPermission('asset.delete');
        $canDispose = Auth::user()->hasPermission('asset.dispose');
        $palette = ['#2f7be0', '#14b8a6', '#8b5cf6', '#f59e0b', '#ef4444', '#0ea5e9', '#22c55e'];

        /*
         * Total baris untuk paginasi diambil dari cache (bukan COUNT setiap
         * pindah halaman). Tanpa filter, jumlah tersaring = total.
         */
        $hasFilter = collect(['search_asset', 'category_id', 'sub_category_id', 'vendor_id', 'status', 'created_from', 'created_to', 'branch_id'])
            ->contains(fn ($k) => $request->filled($k))
            || filled($request->input('search.value'));

        $total = (int) \App\Services\Asset\AssetStats::remember((int) $companyId, 'list-total', fn () => Asset::query()
            ->where('company_id', $companyId)
            ->inService()
            ->count());

        $table = DataTables::eloquent($query)->setTotalRecords($total);

        if (!$hasFilter) {
            $table->setFilteredRecords($total);
        }

        return $table
            ->addIndexColumn()
            ->addColumn('checkbox', function ($asset) {
                return '<div class="text-center"><input type="checkbox" class="form-check-input asset-checkbox" value="' . $asset->id . '"></div>';
            })
            ->editColumn('asset_code', function ($asset) {
                return '<a href="' . route('assets.show', encryptId($asset->id)) . '" class="al-code">' . e($asset->asset_code) . '</a>';
            })
            ->editColumn('asset_name', function ($asset) {
                $category = trim(($asset->category->category_name ?? '') . ($asset->subCategory ? ' › ' . $asset->subCategory->sub_category_name : ''));
                $meta = trim(implode(' · ', array_filter([$category, trim($asset->brand . ' ' . $asset->model)])));

                return '<div class="al-name">' . e($asset->asset_name)
                    . ($asset->quantityLabel() ? ' <span class="al-chip al-chip-blue">× ' . e($asset->quantityLabel()) . '</span>' : '') . '</div>'
                    . ($meta !== '' ? '<div class="al-meta">' . e($meta) . '</div>' : '');
            })
            ->addColumn('responsible_name', function ($asset) use ($palette) {
                $user = $asset->responsibleUser;

                if (!$user) {
                    return '<span class="al-muted">—</span>';
                }

                $initials = collect(explode(' ', trim($user->name)))->filter()->take(2)
                    ->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');

                return '<span class="al-holder"><span class="al-ava" style="background:' . $palette[$user->id % count($palette)] . '">'
                    . e($initials) . '</span>' . e($user->name) . '</span>';
            })
            ->editColumn('location', function ($asset) {
                $location = $asset->location ? e($asset->location) : '<span class="al-muted">—</span>';

                // Nama cabang ditampilkan bila perusahaan punya lebih dari satu cabang.
                if ($asset->branch && !$asset->branch->is_head_office) {
                    $location .= '<div class="al-muted small"><i class="bi bi-diagram-3"></i> ' . e($asset->branch->branch_name) . '</div>';
                }

                return $location;
            })
            ->addColumn('vendor_name', function ($asset) {
                return $asset->vendor ? e($asset->vendor->vendor_name) : '<span class="al-muted">—</span>';
            })
            ->editColumn('purchase_price', function ($asset) {
                return $asset->purchase_price === null
                    ? '<span class="al-muted">—</span>'
                    : 'Rp' . number_format($asset->purchase_price, 0, ',', '.');
            })
            ->editColumn('status', function ($asset) {
                $status = match ((int) $asset->status) {
                    Asset::STATUS_ACTIVE => '<span class="al-chip al-chip-teal">Aktif</span>',
                    Asset::STATUS_DISPOSED => '<span class="al-chip al-chip-red">Dihapuskan</span>',
                    default => '<span class="al-chip al-chip-gray">Tidak aktif</span>',
                };

                if ($asset->asset_condition) {
                    $status .= ' <span class="al-chip al-chip-blue">' . ($asset->asset_condition === 'new' ? 'Baru' : 'Bekas') . '</span>';
                }

                return $status;
            })
            ->addColumn('action', function ($asset) use ($canEdit, $canDelete, $canDispose) {
                $id = encryptId($asset->id);
                $html = '<div class="al-actions">'
                    . '<a href="' . route('assets.show', $id) . '" class="al-btn" title="Detail"><i class="bi bi-eye"></i></a>';

                if ($canEdit && !$asset->isDisposed()) {
                    $html .= '<a href="' . route('assets.assignment.index', $id) . '" class="al-btn" title="Serahkan / pindahkan"><i class="bi bi-arrow-left-right"></i></a>'
                        . '<a href="' . route('assets.edit', $id) . '" class="al-btn" title="Ubah"><i class="bi bi-pencil"></i></a>';
                }

                if ($canDispose && !$asset->isDisposed()) {
                    $html .= '<a href="' . route('assets.show', ['id' => $id, 'dispose' => 1]) . '" class="al-btn al-btn-danger" title="Hapuskan aset (rusak, hilang, dijual, dihibahkan)"><i class="bi bi-archive"></i></a>';
                }

                if ($canDelete) {
                    $html .= '<button type="button" class="al-btn al-btn-danger btn-delete" data-id="' . $id . '" title="Hapus"><i class="bi bi-trash"></i></button>';
                }

                return $html . '</div>';
            })
            ->rawColumns(['checkbox', 'asset_code', 'asset_name', 'responsible_name', 'location', 'vendor_name', 'purchase_price', 'status', 'action'])
            ->make(true);
    }

    /**
     * Export daftar aset (.xlsx). Mengikuti pencarian / filter di halaman daftar aset bila ada.
     */
    public function export(Request $request)
    {
        $companyId = Auth::user()->company_id;
        $search = trim((string) $request->query('search', ''));

        $assets = Asset::query()
            ->with(['category:id,category_name', 'subCategory:id,sub_category_name', 'vendor:id,vendor_name', 'responsibleUser:id,name'])
            ->where('company_id', $companyId)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('asset_code', 'like', "%{$search}%")
                ->orWhere('asset_name', 'like', "%{$search}%")
                ->orWhere('serial_number', 'like', "%{$search}%")
                ->orWhere('location', 'like', "%{$search}%")))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', (int) $request->query('category_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', (int) $request->query('status')), fn ($q) => $q->inService())
            ->orderBy('asset_code')
            ->get();

        $excel = \App\Services\Reports\SpreadsheetExporter::forCurrentUser();
        $excel->table('Aset', 'Daftar Aset', [
            ['key' => 'asset_code', 'label' => 'Kode aset', 'width' => 16],
            ['key' => 'asset_name', 'label' => 'Nama aset', 'width' => 30],
            ['key' => 'category.category_name', 'label' => 'Kategori', 'width' => 18],
            ['key' => 'subCategory.sub_category_name', 'label' => 'Sub kategori', 'width' => 18],
            ['key' => 'brand', 'label' => 'Merek', 'width' => 14],
            ['key' => 'model', 'label' => 'Model', 'width' => 16],
            ['key' => 'serial_number', 'label' => 'No. seri', 'width' => 18],
            ['label' => 'Kondisi', 'width' => 10, 'value' => fn ($a) => match ($a->asset_condition) { 'new' => 'Baru', 'used' => 'Bekas', default => $a->asset_condition }],
            ['label' => 'Status', 'width' => 11, 'value' => fn ($a) => $a->statusLabel()],
            ['key' => 'location', 'label' => 'Lokasi', 'width' => 20],
            ['key' => 'responsibleUser.name', 'label' => 'Pemegang', 'width' => 20],
            ['key' => 'vendor.vendor_name', 'label' => 'Vendor', 'width' => 20],
            ['key' => 'purchase_date', 'label' => 'Tgl. beli', 'type' => 'date', 'width' => 12],
            ['key' => 'purchase_price', 'label' => 'Harga beli', 'type' => 'money', 'width' => 16],
            ['label' => 'Nilai buku (estimasi)', 'type' => 'money', 'width' => 18, 'value' => fn ($a) => \App\Support\AssetValuation::bookValue($a)['value'] ?? $a->purchase_price],
            ['key' => 'warranty_end', 'label' => 'Garansi s/d', 'type' => 'date', 'width' => 12],
            ['key' => 'next_maintenance_date', 'label' => 'Maintenance berikutnya', 'type' => 'date', 'width' => 14],
            ['key' => 'created_at', 'label' => 'Dicatat', 'type' => 'date', 'width' => 12],
        ], $assets, $assets->count() . ' aset · total harga beli Rp' . number_format((float) $assets->sum('purchase_price'), 0, ',', '.'));

        return $excel->download('Vasetra-Aset-' . now()->format('Ymd-His'));
    }


    /**
     * =========================================================================
     * STORE ASSET
     * =========================================================================
     */
    public function store(Request $request)
    {
        $companyId = Auth::user()->company_id;

        $validator = Validator::make(
            $request->all(),
            [
                'asset_name' => [
                    'required',
                    'string',
                    'max:255'
                ],
                'category_id' => [
                    'required'
                ],
                'sub_category_id' => [
                    'nullable'
                ],
                'vendor_id' => [
                    'required',
                    'exists:vendors,id'
                ],
                'responsible_user_id' => [
                    'nullable',
                    'exists:users,id'
                ],
                'brand' => [
                    'nullable',
                    'string',
                    'max:100'
                ],
                'model' => [
                    'nullable',
                    'string',
                    'max:150'
                ],
                'serial_number' => [
                    'nullable',
                    'string',
                    'max:150'
                ],
                'description' => [
                    'nullable',
                    'string'
                ],
                // Kolom NOT NULL: wajib diisi (new = baru, used = bekas).
                'asset_condition' => [
                    'required',
                    'in:new,used'
                ],
                'purchase_date' => [
                    'nullable',
                    'date'
                ],
                'purchase_price' => [
                    'nullable',
                    'numeric',
                    'min:0'
                ],
                'purchase_invoice' => [
                    'nullable',
                    'string',
                    'max:100'
                ],
                'depreciation_method' => [
                    'nullable',
                    'string',
                    'max:50'
                ],
                'useful_life' => [
                    'nullable',
                    'integer',
                    'min:1'
                ],
                'residual_value' => [
                    'nullable',
                    'numeric',
                    'min:0'
                ],
                'depreciation_start_date' => [
                    'nullable',
                    'date'
                ],
                'warranty_start' => [
                    'nullable',
                    'date'
                ],
                'warranty_end' => [
                    'nullable',
                    'date',
                    'after_or_equal:warranty_start'
                ],
                'warranty_note' => [
                    'nullable',
                    'string'
                ],

                /*
                |--------------------------------------------------------------------------
                | MAINTENANCE
                |--------------------------------------------------------------------------
                */

                'maintenance_required' => [
                    'required',
                    'boolean'
                ],

                'maintenance_type' => [
                    'required_if:maintenance_required,1',
                    'nullable',
                    'string',
                    'in:preventive,corrective',
                ],

                'maintenance_trigger' => [
                    'required_if:maintenance_required,1',
                    'nullable',
                    'string',
                    'in:calendar',
                ],

                'maintenance_interval' => [
                    'required_if:maintenance_required,1',
                    'nullable',
                    'integer',
                    'min:1'
                ],

                'maintenance_interval_unit' => [
                    'required_if:maintenance_required,1',
                    'nullable',
                    'in:day,week,month,year'
                ],

                'maintenance_start_date' => [
                    'required_if:maintenance_required,1',
                    'nullable',
                    'date'
                ],

                'last_maintenance_date' => [
                    'nullable',
                    'date'
                ],

                'next_maintenance_date' => [
                    'nullable',
                    'date'
                ],

                'location' => [
                    'nullable',
                    'string',
                    'max:255'
                ],

                'status' => [
                    'required',
                    'integer',
                    'in:0,1'
                ],

                'asset_photos' => [
                    'nullable',
                    'array',
                    'max:6'
                ],

                'asset_photos.*' => [
                    'file',
                    'max:5120',
                    'mimes:jpg,jpeg,png'
                ],

                'invoice_documents' => [
                    'nullable',
                    'array',
                    'max:5'
                ],

                'invoice_documents.*' => [
                    'file',
                    'max:10240',
                    'mimes:pdf,jpg,jpeg,png'
                ],

                // Approval aset (opsional per perusahaan).
                'asset_request_id' => ['nullable', 'integer'],
                'entry_reason' => ['nullable', 'string', 'max:20'],
                'entry_note' => ['nullable', 'string', 'max:300'],
            ],
            [
                'asset_name.required' =>
                    __('Nama asset wajib diisi.'),

                'category_id.required' =>
                    __('Kategori wajib dipilih atau diisi.'),

                'vendor_id.required' =>
                    __('Vendor wajib dipilih.'),

                'vendor_id.exists' =>
                    __('Vendor tidak valid.'),

                'responsible_user_id.exists' =>
                    __('Responsible user tidak valid.'),

                'purchase_price.numeric' =>
                    __('Harga pembelian harus berupa angka.'),

                'purchase_price.min' =>
                    __('Harga pembelian tidak boleh kurang dari 0.'),

                'useful_life.integer' =>
                    __('Umur manfaat harus berupa angka.'),

                'useful_life.min' =>
                    __('Umur manfaat minimal 1 tahun.'),

                'warranty_end.after_or_equal' =>
                    __('Tanggal akhir warranty tidak boleh sebelum tanggal mulai.'),

                'maintenance_type.required_if' =>
                    __('Jenis maintenance wajib dipilih jika maintenance aktif.'),

                'maintenance_trigger.required_if' =>
                    __('Trigger maintenance wajib dipilih jika maintenance aktif.'),

                'maintenance_interval.required_if' =>
                    __('Interval maintenance wajib diisi jika maintenance aktif.'),

                'maintenance_interval_unit.required_if' =>
                    __('Satuan interval maintenance wajib dipilih jika maintenance aktif.'),

                'maintenance_start_date.required_if' =>
                    __('Tanggal mulai maintenance wajib diisi jika maintenance aktif.'),

                'status.required' =>
                    __('Status wajib dipilih.'),

                'asset_condition.required' =>
                    __('Kondisi aset wajib dipilih (baru / bekas).'),

                'asset_condition.in' =>
                    __('Kondisi aset harus new (baru) atau used (bekas).'),

                'asset_photos.max' =>
                    __('Foto asset maksimal 6 file.'),

                'asset_photos.*.file' =>
                    __('File foto tidak valid.'),

                'asset_photos.*.max' =>
                    __('Ukuran setiap foto maksimal 5 MB.'),

                'asset_photos.*.mimes' =>
                    __('Foto hanya boleh JPG, JPEG atau PNG.'),

                'invoice_documents.max' =>
                    __('Dokumen maksimal 5 file.'),

                'invoice_documents.*.file' =>
                    __('File dokumen tidak valid.'),

                'invoice_documents.*.max' =>
                    __('Ukuran setiap dokumen maksimal 10 MB.'),

                'invoice_documents.*.mimes' =>
                    __('Dokumen hanya boleh PDF, JPG, JPEG atau PNG.'),
            ]
        );

        if ($validator->fails()) {

            return response()->json([
                'success' => false,
                'message' => __('Validasi gagal.'),
                'errors' => $validator->errors()
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | APPROVAL ASET (bila diaktifkan perusahaan)
        |--------------------------------------------------------------------------
        | OFF = perilaku lama. ON = aset dari permintaan yang disetujui, di bawah
        | batas nilai, atau input langsung oleh pemilik hak dengan alasan.
        */

        $assetRequests = app(\App\Services\Asset\AssetRequestService::class);
        $entry = $assetRequests->entryPolicy(
            Auth::user(),
            (float) $request->input('purchase_price', 0),
            $request->filled('asset_request_id') ? (int) $request->input('asset_request_id') : null,
            $request->input('entry_reason')
        );

        if (!$entry['allowed']) {
            return response()->json([
                'success' => false,
                'message' => $entry['message'],
                'errors' => ['asset_request' => [$entry['message']]],
            ], 422);
        }

        $entryNote = null;
        if ($entry['source'] === 'direct') {
            $entryNote = \Illuminate\Support\Str::limit(
                \App\Services\Asset\AssetRequestService::DIRECT_REASONS[$request->input('entry_reason')]
                . ($request->filled('entry_note') ? ': ' . trim((string) $request->input('entry_note')) : ''),
                490,
                ''
            );
        }


        /*
        |--------------------------------------------------------------------------
        | PLAN LIMIT - MANUAL ASSET
        |--------------------------------------------------------------------------
        |
        | Cek dilakukan sebelum transaction dan sebelum file upload.
        |
        | Sumber limit:
        | plans.max_assets
        |
        */

        if (!PlanLimitHelper::canAddAssets(1)) {

            $limit =
                PlanLimitHelper::maxAssets();

            $current =
                PlanLimitHelper::currentAssets();

            return response()->json([
                'success' => false,
                'errors' => [
                    'plan_limit' => [
                        "Batas asset pada paket Anda adalah {$limit} asset. " .
                        "Saat ini sudah terdapat {$current} asset. " .
                        "Silakan upgrade subscription untuk menambah asset."
                    ]
                ]
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | STORAGE LIMIT - MANUAL ASSET
        |--------------------------------------------------------------------------
        | Hitung foto dan dokumen baru sebelum membuat asset atau
        | menyimpan file fisik.
        */

        $storageFiles = [];

        $photos = $request->file('asset_photos', []);
        $invoices = $request->file('invoice_documents', []);

        if (is_array($photos)) {
            $storageFiles = array_merge($storageFiles, $photos);
        }

        if (is_array($invoices)) {
            $storageFiles = array_merge($storageFiles, $invoices);
        }

        $storageUsedBytes = CompanyStorage::usedBytes($companyId);
        $storageLimitBytes = CompanyStorage::limitBytes($companyId);
        $storageIncomingBytes = CompanyStorage::uploadBytes($storageFiles);
        $storageProjectedBytes = $storageUsedBytes + $storageIncomingBytes;
        
        if (
            $storageIncomingBytes > 0
            && $storageProjectedBytes > $storageLimitBytes
        ) {
            $storageRemainingBytes = max(
                0,
                $storageLimitBytes - $storageUsedBytes
            );

            $storageExcessBytes = max(
                0,
                $storageProjectedBytes - $storageLimitBytes
            );

            return response()->json([
                'success' => false,
                'errors' => [
                    'storage_limit' => [
                        'Kapasitas storage tidak mencukupi. '
                        . 'Terpakai: '
                        . CompanyStorage::formatBytes($storageUsedBytes)
                        . ', kuota: '
                        . CompanyStorage::formatBytes($storageLimitBytes)
                        . ', file baru: '
                        . CompanyStorage::formatBytes($storageIncomingBytes)
                        . ', sisa kuota: '
                        . CompanyStorage::formatBytes($storageRemainingBytes)
                        . ', perkiraan pemakaian setelah upload: '
                        . CompanyStorage::formatBytes($storageProjectedBytes)
                        . ', kelebihan kuota: '
                        . CompanyStorage::formatBytes($storageExcessBytes)
                        . '. Hapus file yang tidak diperlukan atau upgrade paket.'
                    ]
                ],
                'storage' => [
                    'used_bytes' => $storageUsedBytes,
                    'limit_bytes' => $storageLimitBytes,
                    'incoming_bytes' => $storageIncomingBytes,
                    'remaining_bytes' => $storageRemainingBytes,
                    'projected_bytes' => $storageProjectedBytes,
                    'excess_bytes' => $storageExcessBytes,
                ],
            ], 422);
        }
        //tutup pengecekan storage

        DB::beginTransaction();

        $uploadedImagePaths = [];
        $uploadedInvoicePaths = [];

        try {

            /*
            |--------------------------------------------------------------------------
            | CATEGORY
            |--------------------------------------------------------------------------
            */

            $categoryValue = $request->category_id;

            if (is_numeric($categoryValue)) {

                $category = Category::where(
                    'company_id',
                    $companyId
                )
                    ->where(
                        'id',
                        $categoryValue
                    )
                    ->first();

                if (!$category) {

                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => __('Kategori tidak valid.')
                    ], 422);
                }

            } else {

                if (
                    !is_string($categoryValue) ||
                    !str_starts_with($categoryValue, 'new:')
                ) {

                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => __('Kategori tidak valid.')
                    ], 422);
                }

                $categoryName = trim(
                    substr($categoryValue, 4)
                );

                if ($categoryName === '') {

                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' =>
                            __('Nama kategori wajib diisi.')
                    ], 422);
                }

                $category = Category::where(
                    'company_id',
                    $companyId
                )
                    ->whereRaw(
                        'LOWER(category_name) = ?',
                        [
                            strtolower($categoryName)
                        ]
                    )
                    ->first();

                if (!$category) {

                    $categoryCode =
                        CodeHelper::generateNumber(
                            'CAT-',
                            Category::class,
                            'category_code',
                            $companyId
                        );

                    $category = Category::create([

                        'company_id' =>
                            $companyId,

                        'category_code' =>
                            $categoryCode,

                        'category_name' =>
                            strtoupper($categoryName),

                        'description' =>
                            null,

                        'status' =>
                            1,
                    ]);
                }
            }


            /*
            |--------------------------------------------------------------------------
            | SUB CATEGORY
            |--------------------------------------------------------------------------
            */

            $subCategoryId = null;

            if ($request->filled('sub_category_id')) {

                $subCategoryValue =
                    $request->sub_category_id;

                if (is_numeric($subCategoryValue)) {

                    $subCategory =
                        SubCategory::where(
                            'company_id',
                            $companyId
                        )
                            ->where(
                                'category_id',
                                $category->id
                            )
                            ->where(
                                'id',
                                $subCategoryValue
                            )
                            ->first();

                    if (!$subCategory) {

                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' =>
                                __('Sub kategori tidak valid.')
                        ], 422);
                    }

                    $subCategoryId =
                        $subCategory->id;

                } else {

                    if (
                        !is_string($subCategoryValue) ||
                        !str_starts_with(
                            $subCategoryValue,
                            'new:'
                        )
                    ) {

                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' =>
                                __('Sub kategori tidak valid.')
                        ], 422);
                    }

                    $subCategoryName =
                        trim(
                            substr(
                                $subCategoryValue,
                                4
                            )
                        );

                    if ($subCategoryName === '') {

                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' =>
                                __('Nama sub kategori wajib diisi.')
                        ], 422);
                    }

                    $subCategory =
                        SubCategory::where(
                            'company_id',
                            $companyId
                        )
                            ->where(
                                'category_id',
                                $category->id
                            )
                            ->whereRaw(
                                'LOWER(sub_category_name) = ?',
                                [
                                    strtolower(
                                        $subCategoryName
                                    )
                                ]
                            )
                            ->first();

                    if (!$subCategory) {

                        $subCategoryCode =
                            CodeHelper::generateNumber(
                                'SUBCAT-',
                                SubCategory::class,
                                'sub_category_code',
                                $companyId
                            );

                        $subCategory =
                            SubCategory::create([

                                'company_id' =>
                                    $companyId,

                                'category_id' =>
                                    $category->id,

                                'sub_category_code' =>
                                    $subCategoryCode,

                                'sub_category_name' =>
                                    strtoupper(
                                        $subCategoryName
                                    ),

                                'description' =>
                                    null,

                                'status' =>
                                    1,
                            ]);
                    }

                    $subCategoryId =
                        $subCategory->id;
                }
            }


            /*
            |--------------------------------------------------------------------------
            | VENDOR
            |--------------------------------------------------------------------------
            */

            $vendorExists =
                Vendor::where(
                    'company_id',
                    $companyId
                )
                    ->where(
                        'id',
                        $request->vendor_id
                    )
                    ->exists();

            if (!$vendorExists) {

                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => __('Vendor tidak valid.')
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | RESPONSIBLE USER
            |--------------------------------------------------------------------------
            */

            // Cabang aset baru: pilihan form (bila valid) atau cabang user / Kantor Pusat.
            $assetBranchId = \App\Support\BranchAccess::find((int) $companyId, $request->branch_id)?->id
                ?? \App\Support\BranchAccess::defaultBranchId((int) $companyId);

            if ($request->filled('responsible_user_id')) {

                $userExists =
                    User::where(
                        'company_id',
                        $companyId
                    )
                        // Penanggung jawab harus di cabang aset.
                        ->where('branch_id', $assetBranchId)
                        ->where(
                            'id',
                            $request->responsible_user_id
                        )
                        ->exists();

                if (!$userExists) {

                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' =>
                            __('Penanggung jawab tidak valid atau tidak berada di cabang aset.')
                    ], 422);
                }
            }


            /*
            |--------------------------------------------------------------------------
            | ASSET CODE
            |--------------------------------------------------------------------------
            */

            $assetCode =
                CodeHelper::generateNumber(
                    'AST-',
                    Asset::class,
                    'asset_code',
                    $companyId
                );


            /*
            |--------------------------------------------------------------------------
            | QR TOKEN
            |--------------------------------------------------------------------------
            */

            $qrToken =
                Str::uuid()->toString();


            /*
            |--------------------------------------------------------------------------
            | MAINTENANCE NEXT DATE
            |--------------------------------------------------------------------------
            */

            $maintenanceRequired =
                $request->boolean('maintenance_required');

            $nextMaintenanceDate = null;

            if ($maintenanceRequired) {

                if (
                    $request->filled(
                        'next_maintenance_date'
                    )
                ) {

                    $nextMaintenanceDate =
                        Carbon::parse(
                            $request->next_maintenance_date
                        );

                } else {

                    $nextMaintenanceDate =
                        $this->calculateNextMaintenanceDate(
                            $request
                        );
                }
            }


            /*
            |--------------------------------------------------------------------------
            | CREATE ASSET
            |--------------------------------------------------------------------------
            */

            $asset = Asset::create([

                'company_id' =>
                    $companyId,

                'category_id' =>
                    $category->id,

                'sub_category_id' =>
                    $subCategoryId,

                'vendor_id' =>
                    $request->vendor_id,

                'responsible_user_id' =>
                    $request->responsible_user_id,

                'asset_code' =>
                    $assetCode,

                'asset_name' =>
                    strtoupper(
                        trim(
                            $request->asset_name
                        )
                    ),

                'asset_condition' =>
                    $request->asset_condition,

                'brand' =>
                    $request->brand,

                'model' =>
                    $request->model,

                'serial_number' =>
                    $request->serial_number,

                'description' =>
                    $request->description,

                'purchase_date' =>
                    $request->purchase_date,

                'purchase_price' =>
                    $request->purchase_price,

                // Aset kelompok (fitur asset_group): jumlah unit & satuan.
                'quantity' => \App\Support\PlanFeatures::has((int) $companyId, \App\Support\PlanFeatures::ASSET_GROUP)
                    ? min(100000, max(1, (int) $request->input('quantity', 1))) : 1,
                'unit' => \App\Support\PlanFeatures::has((int) $companyId, \App\Support\PlanFeatures::ASSET_GROUP) && filled($request->input('unit'))
                    ? mb_substr(trim((string) $request->input('unit')), 0, 20) : null,

                'purchase_invoice' =>
                    $request->purchase_invoice,

                'depreciation_method' =>
                    $request->depreciation_method,

                'useful_life' =>
                    $request->useful_life,

                'residual_value' =>
                    $request->residual_value ?? 0,

                'depreciation_start_date' =>
                    $request->depreciation_start_date,

                'warranty_start' =>
                    $request->warranty_start,

                'warranty_end' =>
                    $request->warranty_end,

                'warranty_note' =>
                    $request->warranty_note,

                'maintenance_required' =>
                    $maintenanceRequired,

                'maintenance_type' =>
                    $maintenanceRequired
                        ? $request->maintenance_type
                        : null,

                'maintenance_trigger' =>
                    $maintenanceRequired
                        ? $request->maintenance_trigger
                        : null,

                'maintenance_interval' =>
                    $maintenanceRequired
                        ? $request->maintenance_interval
                        : null,

                'maintenance_interval_unit' =>
                    $maintenanceRequired
                        ? $request->maintenance_interval_unit
                        : null,

                'maintenance_start_date' =>
                    $maintenanceRequired
                        ? $request->maintenance_start_date
                        : null,

                'last_maintenance_date' =>
                    $maintenanceRequired
                        ? $request->last_maintenance_date
                        : null,

                'next_maintenance_date' =>
                    $maintenanceRequired
                        ? $nextMaintenanceDate
                        : null,

                'location' =>
                    $request->location,

                // Cabang dari form (bila valid); selain itu otomatis
                // cabang user / Kantor Pusat (lihat Asset::booted).
                'branch_id' =>
                    $assetBranchId,

                'status' =>
                    $request->status,

                'qr_token' =>
                    $qrToken,

                'qr_generated_at' =>
                    now(),

                'asset_request_id' =>
                    $entry['request']?->id,

                'entry_source' =>
                    $entry['source'],

                'entry_note' =>
                    $entryNote,
            ]);


            /*
            |--------------------------------------------------------------------------
            | INITIAL ASSIGNMENT HISTORY
            |--------------------------------------------------------------------------
            |
            | Jika asset dibuat dan langsung diberikan kepada user,
            | buat record history assignment pertama.
            |
            | Jika responsible_user_id kosong, tidak membuat history.
            |
            */

            if ($request->filled('responsible_user_id')) {

                AssetAssignment::create([

                    'asset_id' =>
                        $asset->id,

                    'user_id' =>
                        $request->responsible_user_id,

                    'start_at' =>
                        now(),

                    'end_at' =>
                        null,

                    'assignment_type' =>
                        'initial',

                    'reason' =>
                        'Initial assignment',

                    'notes' =>
                        null,

                    'created_by' =>
                        Auth::id(),
                ]);
            }


            /*
            |--------------------------------------------------------------------------
            | CREATE MAINTENANCE SCHEDULE
            |--------------------------------------------------------------------------
            */

            if (
                $maintenanceRequired &&
                $nextMaintenanceDate
            ) {

                $this->syncMaintenanceSchedule(
                    $asset,
                    $companyId,
                    true,
                    $nextMaintenanceDate
                );
            }


            /*
            |--------------------------------------------------------------------------
            | UPLOAD PHOTOS
            |--------------------------------------------------------------------------
            */

            if ($request->hasFile('asset_photos')) {

                $companyCode = $asset->company->company_code;
                $datePath = now()->format('Y/m/d');

                foreach (
                    $request->file('asset_photos')
                    as $index => $file
                ) {

                    if (!$file->isValid()) {

                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' =>
                                'Salah satu foto gagal diupload: ' .
                                $file->getErrorMessage()
                        ], 422);
                    }

                    $extension =
                        strtolower(
                            $file->getClientOriginalExtension()
                        );

                    $filename =
                        $assetCode . '-' .
                        Str::uuid() .
                        '.' .
                        $extension;

                    $destinationPath =
                        storage_path(
                            'app/public/documents/' .
                            $companyCode .
                            '/assets/img/' .
                            $datePath
                        );

                    if (!is_dir($destinationPath)) {

                        mkdir(
                            $destinationPath,
                            0755,
                            true
                        );
                    }

                    $file->move(
                        $destinationPath,
                        $filename
                    );

                    $path =
                        'documents/' .
                        $companyCode .
                        '/assets/img/' .
                        $datePath . '/' .
                        $filename;

                    $uploadedImagePaths[] =
                        $path;

                    AssetPhoto::create([

                        'asset_id' =>
                            $asset->id,

                        'file_path' =>
                            $path,

                        'original_name' =>
                            $file->getClientOriginalName(),

                        'sort_order' =>
                            $index,
                    ]);
                }
            }


            /*
            |--------------------------------------------------------------------------
            | UPLOAD INVOICE DOCUMENTS
            |--------------------------------------------------------------------------
            */

            if ($request->hasFile('invoice_documents')) {

                $companyCode = $asset->company->company_code;
                $datePath = now()->format('Y/m/d');

                foreach (
                    $request->file('invoice_documents')
                    as $file
                ) {

                    if (!$file->isValid()) {

                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' =>
                                'Salah satu dokumen gagal diupload: ' .
                                $file->getErrorMessage()
                        ], 422);
                    }

                    $extension =
                        strtolower(
                            $file->getClientOriginalExtension()
                        );

                    $filename =
                        $assetCode . '-' .
                        Str::uuid() .
                        '.' .
                        $extension;

                    $destinationPath =
                        storage_path(
                            'app/public/documents/' .
                            $companyCode .
                            '/assets/inv/' .
                            $datePath
                        );

                    if (!is_dir($destinationPath)) {

                        mkdir(
                            $destinationPath,
                            0755,
                            true
                        );
                    }

                    $file->move(
                        $destinationPath,
                        $filename
                    );

                    $path =
                        'documents/' .
                        $companyCode .
                        '/assets/inv/' .
                        $datePath . '/' .
                        $filename;

                    $uploadedInvoicePaths[] =
                        $path;

                    AssetDocument::create([

                        'asset_id' =>
                            $asset->id,

                        'document_type' =>
                            'invoice',

                        'file_path' =>
                            $path,

                        'original_name' =>
                            $file->getClientOriginalName(),
                    ]);
                }
            }


            DB::commit();

            $assetRequests->recordEntry($asset, Auth::user(), $entry);

            $asset->load([
                'photos',
                'documents'
            ]);

            return response()->json([
                'success' => true,
                'message' =>
                    __('Asset berhasil ditambahkan.'),
                'data' =>
                    $asset
            ]);

        } catch (\Throwable $e) {

            DB::rollBack();

            foreach ($uploadedImagePaths as $path) {

                $fullPath =
                    storage_path(
                        'app/public/' . $path
                    );

                if (file_exists($fullPath)) {
                    unlink($fullPath);
                }
            }

            foreach ($uploadedInvoicePaths as $path) {

                $fullPath =
                    storage_path(
                        'app/public/' . $path
                    );

                if (file_exists($fullPath)) {
                    unlink($fullPath);
                }
            }

            Log::error(
                'Gagal menambahkan asset',
                [
                    'message' =>
                        $e->getMessage(),

                    'file' =>
                        $e->getFile(),

                    'line' =>
                        $e->getLine(),

                    'trace' =>
                        $e->getTraceAsString(),
                ]
            );

            return response()->json([
                'success' => false,
                'message' =>
                    __('Gagal menambahkan asset.'),
                'error' =>
                    $e->getMessage()
            ], 500);
        }
    }


    /**
     * =========================================================================
     * EDIT ASSET
     * =========================================================================
     */
    public function edit($id)
    {
        $id = decryptId($id);
        $companyId = Auth::user()->company_id;

        $asset = Asset::where(
            'company_id',
            $companyId
        )
            ->with([
                'photos',
                'documents',
            ])
            ->findOrFail($id);

        if ($asset->isDisposed()) {
            return redirect()
                ->route('assets.show', encryptId($asset->id))
                ->with('error', __('Aset ini sudah dihapuskan sehingga tidak dapat diubah.'));
        }

        $categories = Category::where(
            'company_id',
            $companyId
        )
            ->where('status', 1)
            ->orderBy('category_name')
            ->get();

        $subCategories = SubCategory::where(
            'company_id',
            $companyId
        )
            ->where('status', 1)
            ->orderBy('sub_category_name')
            ->get();

        $vendors = Vendor::where(
            'company_id',
            $companyId
        )
            ->where('status', 1)
            ->orderBy('vendor_name')
            ->get();

        $users = User::where(
            'company_id',
            $companyId
        )
            ->where('status', 1)
            ->orderBy('name')
            ->get();

        return view(
            'dashboard.asset.edit',
            compact(
                'asset',
                'categories',
                'subCategories',
                'vendors',
                'users'
            )
        );
    }


    /**
     * =========================================================================
     * UPDATE ASSET
     * =========================================================================
     */
   
public function update(Request $request)
{
    $companyId = Auth::user()->company_id;

    // Aset dihapuskan terkunci: tolak sebelum validasi agar pesannya jelas.
    if (
        Asset::where('company_id', $companyId)
            ->where('id', (int) $request->input('id'))
            ->where('status', Asset::STATUS_DISPOSED)
            ->exists()
    ) {
        return response()->json([
            'success' => false,
            'message' => __('Aset ini sudah dihapuskan sehingga tidak dapat diubah.'),
        ], 422);
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */

    $validator = Validator::make(
        $request->all(),
        [
            'id' => [
                'required',
                'integer',
            ],

            'asset_name' => [
                'required',
                'string',
                'max:255',
            ],

            'category_id' => [
                'required',
            ],

            'sub_category_id' => [
                'nullable',
            ],

            'vendor_id' => [
                'required',
                'exists:vendors,id',
            ],

            'brand' => [
                'nullable',
                'string',
                'max:100',
            ],

            'model' => [
                'nullable',
                'string',
                'max:150',
            ],

            'serial_number' => [
                'nullable',
                'string',
                'max:150',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'purchase_date' => [
                'nullable',
                'date',
            ],

            'purchase_price' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'purchase_invoice' => [
                'nullable',
                'string',
                'max:100',
            ],

            'depreciation_method' => [
                'nullable',
                'string',
                'max:50',
            ],

            'useful_life' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'residual_value' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'depreciation_start_date' => [
                'nullable',
                'date',
            ],

            'warranty_start' => [
                'nullable',
                'date',
            ],

            'warranty_end' => [
                'nullable',
                'date',
                'after_or_equal:warranty_start',
            ],

            'warranty_note' => [
                'nullable',
                'string',
            ],

            'status' => [
                'required',
                'integer',
                'in:0,1',
            ],

            'delete_images' => [
                'nullable',
                'array',
            ],

            'delete_images.*' => [
                'integer',
            ],

            'asset_photos' => [
                'nullable',
                'array',
            ],

            'asset_photos.*' => [
                'file',
                'max:5120',
                'mimes:jpg,jpeg,png',
            ],

            'delete_invoice_documents' => [
                'nullable',
                'array',
            ],

            'delete_invoice_documents.*' => [
                'integer',
            ],

            'invoice_documents' => [
                'nullable',
                'array',
            ],

            'invoice_documents.*' => [
                'file',
                'max:10240',
                'mimes:pdf,jpg,jpeg,png',
            ],
        ],
        [
            'id.required' =>
                __('ID asset wajib dikirim.'),

            'id.integer' =>
                __('ID asset tidak valid.'),

            'asset_name.required' =>
                __('Nama asset wajib diisi.'),

            'category_id.required' =>
                __('Kategori wajib dipilih atau diisi.'),

            'vendor_id.required' =>
                __('Vendor wajib dipilih.'),

            'vendor_id.exists' =>
                __('Vendor tidak valid.'),

            'purchase_price.numeric' =>
                __('Harga pembelian harus berupa angka.'),

            'purchase_price.min' =>
                __('Harga pembelian tidak boleh kurang dari 0.'),

            'useful_life.integer' =>
                __('Umur manfaat harus berupa angka.'),

            'useful_life.min' =>
                __('Umur manfaat minimal 1 tahun.'),

            'warranty_end.after_or_equal' =>
                __('Tanggal akhir warranty tidak boleh sebelum tanggal mulai.'),

            'status.required' =>
                __('Status wajib dipilih.'),

            'delete_images.*.integer' =>
                __('ID foto tidak valid.'),

            'asset_photos.*.file' =>
                __('File foto tidak valid.'),

            'asset_photos.*.max' =>
                __('Ukuran setiap foto maksimal 5 MB.'),

            'asset_photos.*.mimes' =>
                __('Foto hanya boleh JPG, JPEG atau PNG.'),

            'delete_invoice_documents.*.integer' =>
                __('ID dokumen tidak valid.'),

            'invoice_documents.*.file' =>
                __('File invoice tidak valid.'),

            'invoice_documents.*.max' =>
                __('Ukuran setiap invoice maksimal 10 MB.'),

            'invoice_documents.*.mimes' =>
                __('Invoice hanya boleh PDF, JPG, JPEG atau PNG.'),
        ]
    );

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'message' => __('Validasi gagal.'),
            'errors' => $validator->errors(),
        ], 422);
    }

    /*
    |--------------------------------------------------------------------------
    | FIND ASSET
    |--------------------------------------------------------------------------
    */

    $asset = Asset::where('company_id', $companyId)
        ->where('id', $request->id)
        ->first();

    if (!$asset) {
        return response()->json([
            'success' => false,
            'message' => __('Asset tidak ditemukan.'),
        ], 404);
    }

    if ($asset->isDisposed()) {
        return response()->json([
            'success' => false,
            'message' => __('Aset ini sudah dihapuskan sehingga tidak dapat diubah.'),
        ], 422);
    }


    /*
    |--------------------------------------------------------------------------
    | CHECK STORAGE QUOTA
    |--------------------------------------------------------------------------
    | Update aset yang sudah ada tetap diperbolehkan meskipun
    | jumlah aset sudah mencapai limit paket.
    |
    | Yang dicek hanya penambahan/pengurangan kapasitas storage.
    |--------------------------------------------------------------------------
    */

    $storage = app(CompanyStorage::class);

    // Ambil ID file yang akan dihapus.
    $deleteImageIds = array_values(array_unique(array_filter(
        (array) $request->input('delete_images', []),
        fn ($id) => is_numeric($id)
    )));

    $deleteInvoiceIds = array_values(array_unique(array_filter(
        (array) $request->input('delete_invoice_documents', []),
        fn ($id) => is_numeric($id)
    )));

    // Pastikan file yang dihitung memang milik aset ini.
    $photosToDelete = AssetPhoto::where('asset_id', $asset->id)
        ->whereIn('id', $deleteImageIds)
        ->get();

    $invoicesToDelete = AssetDocument::where('asset_id', $asset->id)
        ->where('document_type', 'invoice')
        ->whereIn('id', $deleteInvoiceIds)
        ->get();

    // Hitung ukuran file lama yang benar-benar akan dihapus.
    $deletedPaths = $photosToDelete
        ->pluck('file_path')
        ->merge($invoicesToDelete->pluck('file_path'))
        ->all();

    $deletedBytes = $storage->deletedBytes($deletedPaths);

    // Hitung ukuran seluruh file baru yang akan diunggah.
    $newPhotoFiles = array_values(array_filter(
        (array) $request->file('asset_photos', [])
    ));

    $newInvoiceFiles = array_values(array_filter(
        (array) $request->file('invoice_documents', [])
    ));

    $incomingFiles = array_merge(
        $newPhotoFiles,
        $newInvoiceFiles
    );

    $incomingBytes = $storage->uploadBytes($incomingFiles);

    // Tolak hanya jika proyeksi penggunaan storage melampaui kuota.
    if (!$storage->canFit(
        $companyId,
        $incomingBytes,
        $deletedBytes
    )) {
        $usedBytes = $storage->usedBytes($companyId);
        $limitBytes = $storage->limitBytes($companyId);

        return response()->json([
            'success' => false,
            'message' => sprintf(
                'Kapasitas storage tidak mencukupi. Terpakai %s MB dari %s MB. File baru: %s MB. File yang dihapus: %s MB. Perkiraan pemakaian setelah update: %s MB. Hapus file lama atau upgrade paket.',
                number_format($usedBytes / 1048576, 2),
                number_format($limitBytes / 1048576, 2),
                number_format($incomingBytes / 1048576, 2),
                number_format($deletedBytes / 1048576, 2),
                number_format(
                    ($usedBytes + $incomingBytes - $deletedBytes) / 1048576,
                    2
                )
            ),
            'storage' => [
                'used_bytes' => $usedBytes,
                'limit_bytes' => $limitBytes,
                'incoming_bytes' => $incomingBytes,
                'deleted_bytes' => $deletedBytes,
            ],
        ], 422);
    }
    //close check storage quota

    DB::beginTransaction();

    $uploadedImagePaths = [];
    $uploadedInvoicePaths = [];

    try {
        /*
        |--------------------------------------------------------------------------
        | CATEGORY
        |--------------------------------------------------------------------------
        */

        $categoryValue = $request->category_id;

        if (is_numeric($categoryValue)) {
            $category = Category::where('company_id', $companyId)
                ->where('id', $categoryValue)
                ->first();

            if (!$category) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => __('Kategori tidak valid.'),
                ], 422);
            }
        } else {
            if (
                !is_string($categoryValue) ||
                !str_starts_with($categoryValue, 'new:')
            ) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => __('Kategori tidak valid.'),
                ], 422);
            }

            $categoryName = trim(substr($categoryValue, 4));

            if ($categoryName === '') {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => __('Nama kategori wajib diisi.'),
                ], 422);
            }

            $category = Category::where('company_id', $companyId)
                ->whereRaw(
                    'LOWER(category_name) = ?',
                    [strtolower($categoryName)]
                )
                ->first();

            if (!$category) {
                $categoryCode = CodeHelper::generateNumber(
                    'CAT-',
                    Category::class,
                    'category_code',
                    $companyId
                );

                $category = Category::create([
                    'company_id' => $companyId,
                    'category_code' => $categoryCode,
                    'category_name' => strtoupper($categoryName),
                    'description' => null,
                    'status' => 1,
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | SUB CATEGORY
        |--------------------------------------------------------------------------
        */

        $subCategoryId = null;

        if ($request->filled('sub_category_id')) {
            $subCategoryValue = $request->sub_category_id;

            if (is_numeric($subCategoryValue)) {
                $subCategory = SubCategory::where('company_id', $companyId)
                    ->where('category_id', $category->id)
                    ->where('id', $subCategoryValue)
                    ->first();

                if (!$subCategory) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => __('Sub kategori tidak valid.'),
                    ], 422);
                }

                $subCategoryId = $subCategory->id;
            } else {
                if (
                    !is_string($subCategoryValue) ||
                    !str_starts_with($subCategoryValue, 'new:')
                ) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => __('Sub kategori tidak valid.'),
                    ], 422);
                }

                $subCategoryName = trim(
                    substr($subCategoryValue, 4)
                );

                if ($subCategoryName === '') {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => __('Nama sub kategori wajib diisi.'),
                    ], 422);
                }

                $subCategory = SubCategory::where('company_id', $companyId)
                    ->where('category_id', $category->id)
                    ->whereRaw(
                        'LOWER(sub_category_name) = ?',
                        [strtolower($subCategoryName)]
                    )
                    ->first();

                if (!$subCategory) {
                    $subCategoryCode = CodeHelper::generateNumber(
                        'SUBCAT-',
                        SubCategory::class,
                        'sub_category_code',
                        $companyId
                    );

                    $subCategory = SubCategory::create([
                        'company_id' => $companyId,
                        'category_id' => $category->id,
                        'sub_category_code' => $subCategoryCode,
                        'sub_category_name' => strtoupper($subCategoryName),
                        'description' => null,
                        'status' => 1,
                    ]);
                }

                $subCategoryId = $subCategory->id;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | VENDOR
        |--------------------------------------------------------------------------
        */

        $vendorExists = Vendor::where('company_id', $companyId)
            ->where('id', $request->vendor_id)
            ->exists();

        if (!$vendorExists) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => __('Vendor tidak valid.'),
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | DELETE EXISTING PHOTOS
        |--------------------------------------------------------------------------
        */

        $deleteImages = $request->input('delete_images', []);

        if (!is_array($deleteImages)) {
            $deleteImages = [];
        }

        $deleteImages = array_values(array_unique(array_filter(
            $deleteImages,
            fn ($id) => is_numeric($id)
        )));

        if (count($deleteImages) > 0) {
            $photosToDelete = AssetPhoto::where('asset_id', $asset->id)
                ->whereIn('id', $deleteImages)
                ->get();

            foreach ($photosToDelete as $photo) {
                $fullPath = storage_path(
                    'app/public/' . $photo->file_path
                );

                if (file_exists($fullPath)) {
                    unlink($fullPath);
                }

                $photo->delete();
            }
        }

        /*
        |--------------------------------------------------------------------------
        | CHECK PHOTO COUNT
        |--------------------------------------------------------------------------
        */

        $remainingPhotoCount = AssetPhoto::where('asset_id', $asset->id)
            ->count();

        $newPhotoFiles = $request->file('asset_photos', []);

        if (!is_array($newPhotoFiles)) {
            $newPhotoFiles = $newPhotoFiles ? [$newPhotoFiles] : [];
        }

        $newPhotoFiles = array_values(array_filter($newPhotoFiles));
        $newPhotoCount = count($newPhotoFiles);

        if ($remainingPhotoCount + $newPhotoCount > 6) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => __('Total foto asset maksimal 6 file.'),
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | UPLOAD NEW PHOTOS
        |--------------------------------------------------------------------------
        */

        if ($newPhotoCount > 0) {
            $lastSortOrder = AssetPhoto::where('asset_id', $asset->id)
                ->max('sort_order');

            $lastSortOrder = $lastSortOrder ?? -1;

            $companyCode = $asset->company->company_code;
            $datePath = now()->format('Y/m/d');

            foreach ($newPhotoFiles as $file) {
                if (!$file->isValid()) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => 'Salah satu foto gagal diupload: '
                            . $file->getErrorMessage(),
                    ], 422);
                }

                $extension = strtolower(
                    $file->getClientOriginalExtension()
                );

                $filename = $asset->asset_code
                    . '-' . Str::uuid()
                    . '.' . $extension;

                $destinationPath = storage_path(
                    'app/public/documents/'
                    . $companyCode
                    . '/assets/img/'
                    . $datePath
                );

                if (!is_dir($destinationPath)) {
                    mkdir($destinationPath, 0755, true);
                }

                $file->move($destinationPath, $filename);

                $path = 'documents/'
                    . $companyCode
                    . '/assets/img/'
                    . $datePath
                    . '/' . $filename;

                $uploadedImagePaths[] = $path;
                $lastSortOrder++;

                AssetPhoto::create([
                    'asset_id' => $asset->id,
                    'file_path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'sort_order' => $lastSortOrder,
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | DELETE EXISTING INVOICE DOCUMENTS
        |--------------------------------------------------------------------------
        */

        $deleteInvoices = $request->input(
            'delete_invoice_documents',
            []
        );

        if (!is_array($deleteInvoices)) {
            $deleteInvoices = [];
        }

        $deleteInvoices = array_values(array_unique(array_filter(
            $deleteInvoices,
            fn ($id) => is_numeric($id)
        )));

        if (count($deleteInvoices) > 0) {
            $documentsToDelete = AssetDocument::where('asset_id', $asset->id)
                ->where('document_type', 'invoice')
                ->whereIn('id', $deleteInvoices)
                ->get();

            foreach ($documentsToDelete as $document) {
                $fullPath = storage_path(
                    'app/public/' . $document->file_path
                );

                if (file_exists($fullPath)) {
                    unlink($fullPath);
                }

                $document->delete();
            }
        }

        /*
        |--------------------------------------------------------------------------
        | CHECK DOCUMENT COUNT
        |--------------------------------------------------------------------------
        */

        $remainingDocumentCount = AssetDocument::where(
            'asset_id',
            $asset->id
        )
            ->where('document_type', 'invoice')
            ->count();

        $newInvoiceFiles = $request->file('invoice_documents', []);

        if (!is_array($newInvoiceFiles)) {
            $newInvoiceFiles = $newInvoiceFiles
                ? [$newInvoiceFiles]
                : [];
        }

        $newInvoiceFiles = array_values(array_filter($newInvoiceFiles));
        $newInvoiceCount = count($newInvoiceFiles);

        if ($remainingDocumentCount + $newInvoiceCount > 5) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => __('Total dokumen invoice maksimal 5 file.'),
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | UPLOAD NEW INVOICE DOCUMENTS
        |--------------------------------------------------------------------------
        */

        if ($newInvoiceCount > 0) {
            $companyCode = $asset->company->company_code;
            $datePath = now()->format('Y/m/d');

            foreach ($newInvoiceFiles as $file) {
                if (!$file->isValid()) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => 'Salah satu invoice gagal diupload: '
                            . $file->getErrorMessage(),
                    ], 422);
                }

                $extension = strtolower(
                    $file->getClientOriginalExtension()
                );

                $filename = $asset->asset_code
                    . '-' . Str::uuid()
                    . '.' . $extension;

                $destinationPath = storage_path(
                    'app/public/documents/'
                    . $companyCode
                    . '/assets/inv/'
                    . $datePath
                );

                if (!is_dir($destinationPath)) {
                    mkdir($destinationPath, 0755, true);
                }

                $file->move($destinationPath, $filename);

                $path = 'documents/'
                    . $companyCode
                    . '/assets/inv/'
                    . $datePath
                    . '/' . $filename;

                $uploadedInvoicePaths[] = $path;

                AssetDocument::create([
                    'asset_id' => $asset->id,
                    'document_type' => 'invoice',
                    'file_path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | UPDATE ASSET
        |--------------------------------------------------------------------------
        | Hanya data umum aset yang diperbarui di halaman ini.
        |
        | Tidak mengubah:
        | - responsible_user_id
        | - location
        | - maintenance_required
        | - maintenance_type
        | - maintenance_trigger
        | - maintenance_interval
        | - maintenance_interval_unit
        | - maintenance_start_date
        | - last_maintenance_date
        | - next_maintenance_date
        |
        | Pengaturan penanggung jawab dilakukan melalui Assign User.
        | Pengaturan jadwal maintenance dilakukan melalui menu Maintenance/Calendar.
        |--------------------------------------------------------------------------
        */

        $asset->update([
            'category_id' => $category->id,
            'sub_category_id' => $subCategoryId,

            'asset_name' => strtoupper(
                trim($request->asset_name)
            ),

            'vendor_id' => $request->vendor_id,
            'brand' => $request->brand,
            'model' => $request->model,
            'serial_number' => $request->serial_number,
            'description' => $request->description,

            'purchase_date' => $request->purchase_date,
            'purchase_price' => $request->purchase_price,
            'purchase_invoice' => $request->purchase_invoice,

            'depreciation_method' => $request->depreciation_method,
            'useful_life' => $request->useful_life,
            'residual_value' => $request->residual_value ?? 0,
            'depreciation_start_date' => $request->depreciation_start_date,

            'status' => $request->status,
        ]);

        // Aset kelompok: jumlah unit hanya diubah bila fitur aktif & form mengirimnya.
        if (\App\Support\PlanFeatures::has((int) $asset->company_id, \App\Support\PlanFeatures::ASSET_GROUP) && $request->has('quantity')) {
            $asset->update([
                'quantity' => min(100000, max(1, (int) $request->input('quantity', 1))),
                'unit' => filled($request->input('unit')) ? mb_substr(trim((string) $request->input('unit')), 0, 20) : null,
            ]);
        }

        // Form edit belum memuat field garansi: hanya ubah bila dikirim,
        // agar garansi hasil import / aplikasi mobile tidak terhapus jadi kosong.
        $warranty = $request->only(['warranty_start', 'warranty_end', 'warranty_note']);

        if ($warranty !== []) {
            $asset->update($warranty);
        }

        /*
        |--------------------------------------------------------------------------
        | JANGAN SYNC MAINTENANCE DI SINI
        |--------------------------------------------------------------------------
        | syncMaintenanceSchedule() sengaja tidak dipanggil agar edit aset
        | tidak mengubah jadwal maintenance yang sudah ada.
        |--------------------------------------------------------------------------
        */

        DB::commit();

        /*
        |--------------------------------------------------------------------------
        | REFRESH DATA
        |--------------------------------------------------------------------------
        */

        $asset->refresh();

        $asset->load([
            'photos',
            'documents',
        ]);

        return response()->json([
            'success' => true,
            'message' => __('Asset berhasil diperbarui.'),
            'data' => $asset,
        ]);

    } catch (\Throwable $e) {
        DB::rollBack();

        /*
        |--------------------------------------------------------------------------
        | CLEANUP NEW PHOTOS
        |--------------------------------------------------------------------------
        */

        foreach ($uploadedImagePaths as $path) {
            $fullPath = storage_path('app/public/' . $path);

            if (file_exists($fullPath)) {
                unlink($fullPath);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | CLEANUP NEW INVOICE DOCUMENTS
        |--------------------------------------------------------------------------
        */

        foreach ($uploadedInvoicePaths as $path) {
            $fullPath = storage_path('app/public/' . $path);

            if (file_exists($fullPath)) {
                unlink($fullPath);
            }
        }

        Log::error('Gagal memperbarui asset', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
            'asset_id' => $request->id ?? null,
            'company_id' => $companyId,
            'delete_images' => $request->input('delete_images', []),
            'delete_invoice_documents' => $request->input(
                'delete_invoice_documents',
                []
            ),
        ]);

        return response()->json([
            'success' => false,
            'message' => __('Gagal memperbarui asset.'),
            'error' => $e->getMessage(),
        ], 500);
    }
}



    /**
     * =========================================================================
     * DELETE ASSET
     * =========================================================================
     */
    public function destroy(Request $request)
    {
        $companyId =
            Auth::user()->company_id;

        // Web: ID terenkripsi (sama seperti link detail/ubah).
        // API mobile (DELETE /api/v1/assets/{id}): ID angka biasa.
        $assetId = $request->is('api/*')
            ? (int) $request->route('id')
            : decryptId((string) $request->route('id'));

        $asset = $assetId
            ? Asset::where('company_id', $companyId)
                ->with(['photos', 'documents'])
                ->where('id', $assetId)
                ->first()
            : null;


        if (!$asset) {

            return response()->json([
                'success' => false,
                'message' =>
                    __('Asset tidak ditemukan.')
            ], 404);
        }


        /*
        |--------------------------------------------------------------------------
        | Hapus data salah input: aset + semua turunannya + file fisiknya,
        | supaya kuota aset & penyimpanan kembali kosong.
        | (Aset rusak/hilang/dijual memakai menu Penghapusan, bukan ini.)
        |--------------------------------------------------------------------------
        */

        $maintenanceIds = Maintenance::withTrashed()
            ->where('company_id', $companyId)
            ->where('asset_id', $asset->id)
            ->pluck('id');

        $requestIds = \App\Models\MaintenanceRequest::query()
            ->where('company_id', $companyId)
            ->where('asset_id', $asset->id)
            ->pluck('id');

        $logIds = \App\Models\MaintenanceRequestLog::query()
            ->whereIn('maintenance_request_id', $requestIds)
            ->pluck('id');

        $disposals = \App\Models\AssetDisposal::query()
            ->where('company_id', $companyId)
            ->where('asset_id', $asset->id);

        // Kumpulkan semua file milik aset ini (dihapus setelah DB berhasil).
        $files = collect()
            ->merge($asset->photos->pluck('file_path'))
            ->merge($asset->documents->pluck('file_path'))
            ->merge(\App\Models\MaintenancePhoto::whereIn('maintenance_id', $maintenanceIds)->pluck('file_path'))
            ->merge(\App\Models\MaintenanceRequestLogPhoto::whereIn('maintenance_request_log_id', $logIds)->pluck('file_path'))
            ->merge((clone $disposals)->pluck('document_path'))
            ->filter()
            ->unique()
            ->values();


        DB::beginTransaction();


        try {

            \App\Models\MaintenanceRequestLogPhoto::whereIn('maintenance_request_log_id', $logIds)->delete();
            \App\Models\MaintenanceRequestLog::whereIn('id', $logIds)->delete();
            \App\Models\MaintenancePhoto::whereIn('maintenance_id', $maintenanceIds)->delete();

            Maintenance::withTrashed()->whereIn('id', $maintenanceIds)->forceDelete();
            \App\Models\MaintenanceRequest::whereIn('id', $requestIds)->delete();

            (clone $disposals)->delete();
            \App\Models\AssetLocationHistory::where('asset_id', $asset->id)->delete();

            $asset->photos()->delete();
            $asset->documents()->delete();

            $asset->delete();


            DB::commit();


            foreach ($files as $path) {
                $fullPath = storage_path('app/public/' . ltrim($path, '/'));

                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }


            return response()->json([
                'success' => true,
                'message' =>
                    __('Asset berhasil dihapus.')
            ]);


        } catch (\Throwable $e) {

            DB::rollBack();


            Log::error(
                'Gagal menghapus asset',
                [

                    'message' =>
                        $e->getMessage(),

                    'asset_id' =>
                        $request->id ?? null,

                    'company_id' =>
                        $companyId,
                ]
            );


            return response()->json([
                'success' => false,
                'message' =>
                    __('Gagal menghapus asset.'),
                'error' =>
                    $e->getMessage()
            ], 500);
        }
    }


    /**
     * =========================================================================
     * SHOW
     * =========================================================================
     */
    public function show($id)
    {
        $id = decryptId($id);
        $companyId = Auth::user()->company_id;

        $asset = Asset::with([
            'category',
            'subCategory',
            'vendor',
            'responsibleUser',
            'photos',
            'documents',
            'currentAssignment',
            'activeMaintenanceRequest.handler',
        ])
            ->withCount('assignments')
            ->where('company_id', $companyId)
            ->findOrFail($id);

        // Ringkasan riwayat untuk panel QR & tab riwayat.
        $assignments = $asset->assignments()->with('user:id,name')->limit(5)->get();

        $maintenances = $asset->maintenances()
            ->with('vendor:id,vendor_name')
            ->orderByDesc('maintenance_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $maintenanceStats = [
            'count' => $asset->maintenances()->where('status', 'completed')->count(),
            'cost' => (float) $asset->maintenances()->where('status', 'completed')->sum('cost'),
        ];

        $bookValue = $this->bookValue($asset);

        // Siklus hidup: riwayat lokasi, penghapusan, status garansi.
        $locationHistories = $asset->locationHistories()->with('creator:id,name')->limit(20)->get();
        $disposals = $asset->disposals()->with(['creator:id,name', 'holder:id,name', 'canceller:id,name'])->get();
        $activeDisposal = $disposals->first(fn ($d) => !$d->isCancelled());
        // Approval penghapusan (opsional per perusahaan).
        $disposalApprovalOn = (bool) Auth::user()->company?->requiresDisposalApproval();
        $pendingDisposal = $asset->pendingDisposalRequest()->with('requester:id,name')->first();
        $warranty = $asset->warrantyStatus();
        $knownLocations = auth()->user()->hasPermission('asset.move')
            ? app(\App\Services\Asset\AssetLifecycleService::class)->knownLocations($companyId)
            : [];

        return view(
            'dashboard.asset.show',
            compact(
                'asset', 'assignments', 'maintenances', 'maintenanceStats', 'bookValue',
                'locationHistories', 'disposals', 'activeDisposal', 'warranty', 'knownLocations',
                'disposalApprovalOn', 'pendingDisposal'
            )
        );
    }

    /**
     * Nilai buku metode garis lurus per hari ini.
     *
     * @return array{value: float, depreciated: float, percent: float}|null
     */
    protected function bookValue(Asset $asset): ?array
    {
        $price = (float) $asset->purchase_price;
        $years = (int) $asset->useful_life;

        if ($asset->depreciation_method !== 'straight_line' || $price <= 0 || $years <= 0) {
            return null;
        }

        $residual = min((float) $asset->residual_value, $price);
        $start = $asset->depreciation_start_date ?? $asset->purchase_date;

        if (!$start) {
            return null;
        }

        $elapsedMonths = max(0, $start->diffInMonths(now()));
        $ratio = min(1, $elapsedMonths / ($years * 12));
        $depreciated = ($price - $residual) * $ratio;

        return [
            'value' => round($price - $depreciated),
            'depreciated' => round($depreciated),
            'percent' => round($ratio * 100, 1),
        ];
    }


    /**
     * =========================================================================
     * QR
     * =========================================================================
     */
    public function qr($id)
    {
        $id = decryptId($id);
        $companyId = Auth::user()->company_id;

        $asset = Asset::where('company_id', $companyId)
            ->where('id', $id)
            ->firstOrFail();

        return view(
            'dashboard.asset.qr',
            compact('asset')
        );
    }


    /**
     * =========================================================================
     * PRINT QR
     * =========================================================================
     */
    public function printQr(Request $request)
    {
        $companyId = Auth::user()->company_id;

        $ids = $request->input('ids', []);

        if (!is_array($ids)) {
            $ids = [$ids];
        }

        $ids = array_filter($ids);

        if (empty($ids)) {

            return redirect()
                ->route('assets.index')
                ->with(
                    'error',
                    __('Silakan pilih asset yang ingin dicetak.')
                );
        }

        $assets = Asset::where('company_id', $companyId)
            ->whereIn('id', $ids)
            ->with([
                'company'
            ])
            ->orderBy('asset_code')
            ->get();

        if ($assets->isEmpty()) {

            return redirect()
                ->route('assets.index')
                ->with(
                    'error',
                    __('Asset tidak ditemukan.')
                );
        }

        return view(
            'dashboard.asset.print-qr',
            compact('assets')
        );
    }


    /**
     * =========================================================================
     * IMPORT
     * =========================================================================
     */
    public function import()
    {
        return view('dashboard.asset.import');
    }


    /**
     * Download Import Template
     */
    public function downloadImportTemplate()
    {
        return Excel::download(
            new AssetImportTemplateExport,
            'asset_import_template.xlsx'
        );
    }


    /**
     * =========================================================================
     * PREVIEW IMPORT
     * =========================================================================
     */
    public function previewImport(Request $request)
    {
        $request->validate([
            'excel_file' => [
                'required',
                'file',
                'mimes:xlsx,xls',
                'max:10240',
            ],
        ]);

        $filePath = null;

        try {

            /*
            |--------------------------------------------------------------------------
            | SIMPAN FILE SEMENTARA
            |--------------------------------------------------------------------------
            */

            $file = $request->file('excel_file');

            $fileName =
                uniqid('asset_import_') .
                '.' .
                $file->getClientOriginalExtension();

            $filePath = $file->storeAs(
                'temp/asset-import',
                $fileName
            );


            /*
            |--------------------------------------------------------------------------
            | FULL PATH
            |--------------------------------------------------------------------------
            */

            $fullPath =
                Storage::path($filePath);


            /*
            |--------------------------------------------------------------------------
            | PREVIEW EXCEL
            |--------------------------------------------------------------------------
            */

            $previewService =
                new ExcelPreviewService();

            $preview =
                $previewService->preview(
                    $fullPath,
                    100
                );

            $totalRows =
                (int) $preview['totalRows'];


            /*
            |--------------------------------------------------------------------------
            | MAX FILE ROWS
            |--------------------------------------------------------------------------
            */

            if ($totalRows > 10000) {

                Storage::delete($filePath);

                return back()
                    ->withInput()
                    ->withErrors([
                        'excel_file' =>
                            'Import ditolak. Maksimal 10.000 data per file. ' .
                            'File Anda memiliki ' .
                            number_format($totalRows) .
                            ' data.',
                    ]);
            }


            /*
            |--------------------------------------------------------------------------
            | PLAN LIMIT - ASSET IMPORT
            |--------------------------------------------------------------------------
            |
            | current asset + jumlah baris Excel
            | tidak boleh melebihi plans.max_assets.
            |
            */

            $maxAssets =
                PlanLimitHelper::maxAssets();

            $currentAssets =
                PlanLimitHelper::currentAssets();

            if (
                $maxAssets > 0 &&
                (
                    $currentAssets +
                    $totalRows
                ) > $maxAssets
            ) {

                Storage::delete($filePath);

                $remaining =
                    max(
                        0,
                        $maxAssets -
                        $currentAssets
                    );

                return back()
                    ->withInput()
                    ->withErrors([
                        'excel_file' =>
                            'Import asset ditolak. ' .
                            'Paket Anda maksimal ' .
                            number_format($maxAssets) .
                            ' asset. ' .
                            'Saat ini sudah ada ' .
                            number_format($currentAssets) .
                            ' asset. ' .
                            'Sisa slot hanya ' .
                            number_format($remaining) .
                            ' asset, sedangkan file berisi ' .
                            number_format($totalRows) .
                            ' data.',
                    ]);
            }


            /*
            |--------------------------------------------------------------------------
            | SIMPAN FILE + TOTAL ROWS KE SESSION
            |--------------------------------------------------------------------------
            */

            // Pratinjau sebelumnya yang tidak dikonfirmasi: hapus filenya.
            $previousFile = session('asset_import_file');

            if ($previousFile && $previousFile !== $filePath) {
                Storage::delete($previousFile);
            }

            session([
                'asset_import_file' =>
                    $filePath,

                'asset_import_total_rows' =>
                    $totalRows,
            ]);


            /*
            |--------------------------------------------------------------------------
            | RETURN PREVIEW
            |--------------------------------------------------------------------------
            */

            return view(
                'dashboard.asset.import-preview',
                [
                    'data' =>
                        $preview['data'],

                    'totalRows' =>
                        $totalRows,

                    'previewRows' =>
                        $preview['previewRows'],
                ]
            );

        } catch (\Throwable $e) {

            Log::error(
                'Asset import preview gagal',
                [
                    'error' =>
                        $e->getMessage(),

                    'trace' =>
                        $e->getTraceAsString(),
                ]
            );

            if (!empty($filePath)) {
                Storage::delete($filePath);
            }

            return back()->with(
                'error',
                'File Excel gagal dibaca: ' .
                $e->getMessage()
            );
        }
    }


    /**
     * =========================================================================
     * IMPORT STORE
     * =========================================================================
     *
     * Tidak membuat Maintenance di sini.
     *
     * Maintenance untuk Asset Import akan dibuat di:
     * ProcessAssetImport::handle()
     *
     */
    public function importStore(Request $request)
    {
        $filePath =
            session('asset_import_file');

        $totalRows =
            (int) session(
                'asset_import_total_rows',
                0
            );

        if (!$filePath) {

            return redirect()
                ->route('assets.import')
                ->with(
                    'error',
                    __('File import tidak ditemukan atau session telah berakhir.')
                );
        }

        try {

            /*
            |--------------------------------------------------------------------------
            | CHECK FILE
            |--------------------------------------------------------------------------
            */

            if (!Storage::exists($filePath)) {

                session()->forget([
                    'asset_import_file',
                    'asset_import_total_rows',
                ]);

                return redirect()
                    ->route('assets.import')
                    ->with(
                        'error',
                        __('File import sudah tidak tersedia. Silakan upload kembali.')
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | CURRENT USER
            |--------------------------------------------------------------------------
            */

            $user = Auth::user();


            /*
            |--------------------------------------------------------------------------
            | PLAN LIMIT - SECOND CHECK
            |--------------------------------------------------------------------------
            |
            | Cek ulang sebelum job masuk queue.
            |
            | Penting karena kondisi asset bisa berubah setelah
            | preview dilakukan.
            |
            */

            $maxAssets =
                PlanLimitHelper::maxAssets();

            $currentAssets =
                PlanLimitHelper::currentAssets();

            if (
                $maxAssets > 0 &&
                (
                    $currentAssets +
                    $totalRows
                ) > $maxAssets
            ) {

                Storage::delete($filePath);

                session()->forget([
                    'asset_import_file',
                    'asset_import_total_rows',
                ]);

                $remaining =
                    max(
                        0,
                        $maxAssets -
                        $currentAssets
                    );

                return redirect()
                    ->route('assets.import')
                    ->with(
                        'error',
                        'Import asset dibatalkan. ' .
                        'Batas paket Anda adalah ' .
                        number_format($maxAssets) .
                        ' asset. ' .
                        'Saat ini sudah ada ' .
                        number_format($currentAssets) .
                        ' asset. ' .
                        'Sisa slot hanya ' .
                        number_format($remaining) .
                        ' asset.'
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | CREATE IMPORT HISTORY
            |--------------------------------------------------------------------------
            */

            $history = ImportHistory::create([

                'company_id' =>
                    $user->company_id,

                'user_id' =>
                    $user->id,

                'module' =>
                    'asset',

                'file_name' =>
                    basename($filePath),

                'total_rows' =>
                    $totalRows,

                'success_rows' =>
                    0,

                'failed_rows' =>
                    0,

                'status' =>
                    'processing',

                'started_at' =>
                    null,

                'finished_at' =>
                    null,
            ]);


            /*
            |--------------------------------------------------------------------------
            | DISPATCH JOB
            |--------------------------------------------------------------------------
            */

            ProcessAssetImport::dispatch(
                $history->id,
                $filePath
            );


            /*
            |--------------------------------------------------------------------------
            | CLEAR SESSION
            |--------------------------------------------------------------------------
            */

            session()->forget([
                'asset_import_file',
                'asset_import_total_rows',
            ]);


            /*
            |--------------------------------------------------------------------------
            | REDIRECT
            |--------------------------------------------------------------------------
            */

            return redirect()
                ->route('import.history')
                ->with(
                    'success',
                    __('Import asset berhasil dimasukkan ke antrian. Proses akan berjalan di background.')
                );

        } catch (\Throwable $e) {

            Log::error(
                'Asset import queue gagal',
                [
                    'error' =>
                        $e->getMessage(),

                    'file' =>
                        $filePath,
                ]
            );

            return redirect()
                ->route('assets.import')
                ->with(
                    'error',
                    'Import gagal dimasukkan ke antrian: ' .
                    $e->getMessage()
                );
        }
    }


    /**
     * =========================================================================
     * IMPORT HISTORY
     * =========================================================================
     */
    public function importHistory()
    {
        return view(
            'dashboard.asset.import-history'
        );
    }


    /**
     * =========================================================================
     * IMPORT HISTORY PROGRESS
     * =========================================================================
     */
    public function importHistoryProgress()
    {
        $histories =
            ImportHistory::where(
                'company_id',
                Auth::user()->company_id
            )
                ->where(
                    'module',
                    'asset'
                )
                ->latest()
                ->get();

        $data =
            $histories->map(
                function ($history) {

                    $total =
                        (int) $history->total_rows;

                    $success =
                        (int) $history->success_rows;

                    $failed =
                        (int) $history->failed_rows;

                    $processed =
                        $success +
                        $failed;

                    $progress =
                        $total > 0
                            ? min(
                                round(
                                    ($processed / $total) *
                                    100
                                ),
                                100
                            )
                            : 0;


                    /*
                    |--------------------------------------------------------------------------
                    | DURATION
                    |--------------------------------------------------------------------------
                    */

                    $duration = null;

                    if ($history->started_at) {

                        $endTime =
                            $history->finished_at ??
                            now();

                        $seconds =
                            $history->started_at
                                ->diffInSeconds(
                                    $endTime
                                );

                        $hours =
                            intdiv(
                                $seconds,
                                3600
                            );

                        $minutes =
                            intdiv(
                                $seconds % 3600,
                                60
                            );

                        $remainingSeconds =
                            $seconds % 60;


                        if ($hours > 0) {

                            $duration =
                                $hours . ' jam';

                            if ($minutes > 0) {

                                $duration .=
                                    ' ' .
                                    $minutes .
                                    ' menit';
                            }

                            if (
                                $remainingSeconds >
                                0
                            ) {

                                $duration .=
                                    ' ' .
                                    $remainingSeconds .
                                    ' detik';
                            }

                        } elseif ($minutes > 0) {

                            $duration =
                                $minutes .
                                ' menit';

                            if (
                                $remainingSeconds >
                                0
                            ) {

                                $duration .=
                                    ' ' .
                                    $remainingSeconds .
                                    ' detik';
                            }

                        } else {

                            $duration =
                                $remainingSeconds .
                                ' detik';
                        }


                        if (
                            $history->status ===
                            'processing'
                        ) {

                            $duration .=
                                ' (berjalan)';
                        }
                    }


                    return [

                        'id' =>
                            $history->id,

                        'file_name' =>
                            $history->file_name,

                        'total_rows' =>
                            $total,

                        'success_rows' =>
                            $success,

                        'failed_rows' =>
                            $failed,

                        'processed_rows' =>
                            $processed,

                        'progress' =>
                            $progress,

                        'status' =>
                            $history->status,

                        'started_at' =>
                            $history->started_at
                                ? $history
                                    ->started_at
                                    ->format(
                                        'd M Y H:i:s'
                                    )
                                : null,

                        'finished_at' =>
                            $history->finished_at
                                ? $history
                                    ->finished_at
                                    ->format(
                                        'd M Y H:i:s'
                                    )
                                : null,

                        'duration' =>
                            $duration,
                    ];
                }
            );

        return response()->json($data);
    }


    /**
     * =========================================================================
     * CALCULATE NEXT MAINTENANCE DATE
     * =========================================================================
     */
    private function calculateNextMaintenanceDate(
        Request $request
    ): ?Carbon {

        if (
            !$request->boolean(
                'maintenance_required'
            )
        ) {
            return null;
        }


        $startDate =
            $request->maintenance_start_date;

        $interval =
            $request->maintenance_interval;

        $unit =
            $request->maintenance_interval_unit;

        if (
            !$startDate ||
            !$interval ||
            !$unit
        ) {
            return null;
        }


        $date =
            Carbon::parse(
                $startDate
            );

        $interval =
            (int) $interval;


        switch ($unit) {

            case 'day':

                return $date
                    ->copy()
                    ->addDays(
                        $interval
                    );

            case 'week':

                return $date
                    ->copy()
                    ->addWeeks(
                        $interval
                    );

            case 'month':

                return $date
                    ->copy()
                    ->addMonths(
                        $interval
                    );

            case 'year':

                return $date
                    ->copy()
                    ->addYears(
                        $interval
                    );

            default:

                return null;
        }
    }


    /**
     * =========================================================================
     * SYNC MAINTENANCE SCHEDULE
     * =========================================================================
     */
    private function syncMaintenanceSchedule(
        Asset $asset,
        int $companyId,
        bool $maintenanceRequired,
        ?Carbon $nextMaintenanceDate
    ): void {

        /*
        |--------------------------------------------------------------------------
        | MAINTENANCE OFF
        |--------------------------------------------------------------------------
        */

        if (
            !$maintenanceRequired ||
            !$nextMaintenanceDate
        ) {

            Maintenance::where(
                'company_id',
                $companyId
            )
                ->where(
                    'asset_id',
                    $asset->id
                )
                ->where(
                    'status',
                    'scheduled'
                )
                ->delete();

            return;
        }


        /*
        |--------------------------------------------------------------------------
        | CARI SCHEDULE AKTIF
        |--------------------------------------------------------------------------
        */

        $activeMaintenance =
            Maintenance::where(
                'company_id',
                $companyId
            )
                ->where(
                    'asset_id',
                    $asset->id
                )
                ->where(
                    'status',
                    'scheduled'
                )
                ->orderBy(
                    'maintenance_date'
                )
                ->first();


        /*
        |--------------------------------------------------------------------------
        | UPDATE EXISTING SCHEDULE
        |--------------------------------------------------------------------------
        */

        if ($activeMaintenance) {

            $activeMaintenance->update([

                'maintenance_date' =>
                    $nextMaintenanceDate,

                'maintenance_type' =>
                    $asset->maintenance_type,

                'vendor_id' =>
                    $asset->vendor_id,
            ]);

            return;
        }


        /*
        |--------------------------------------------------------------------------
        | CREATE NEW SCHEDULE
        |--------------------------------------------------------------------------
        */

        Maintenance::create([

            'company_id' =>
                $companyId,

            'asset_id' =>
                $asset->id,

            'maintenance_code' =>
                $this->generateMaintenanceCode(
                    $companyId
                ),

            'maintenance_date' =>
                $nextMaintenanceDate,

            'maintenance_type' =>
                $asset->maintenance_type,

            'vendor_id' =>
                $asset->vendor_id,

            'status' =>
                'scheduled',

            'description' =>
                null,

            'notes' =>
                null,

            'created_by' =>
                Auth::id(),
        ]);
    }


    /**
     * =========================================================================
     * GENERATE MAINTENANCE CODE
     * =========================================================================
     */
    private function generateMaintenanceCode(
        int $companyId
    ): string {

        do {

            $code =
                'MNT-' .
                strtoupper(
                    Str::random(10)
                );

        } while (
            Maintenance::where(
                'company_id',
                $companyId
            )
                ->where(
                    'maintenance_code',
                    $code
                )
                ->exists()
        );

        return $code;
    }
}
