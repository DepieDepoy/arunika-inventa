<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Services\CompanyStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Upload foto aset massal.
 *
 * Pengguna memilih satu folder di komputernya. Di dalamnya ada sub-folder bernama
 * KODE ASET berisi foto dengan nama bebas (atau file langsung bernama KODE.jpg / KODE_2.jpg).
 * Browser mengirim foto sedikit demi sedikit (beberapa file per request), sehingga
 * ribuan foto tetap aman tanpa satu upload raksasa.
 *
 * Setiap foto disimpan PERSIS seperti upload foto di form aset: nama acak
 * ({kode}-{uuid}.ext) di documents/{kode PT}/assets/img/{Y/m/d}, tercatat di
 * asset_photos (asset_id) dan ikut terhitung kuota storage PT. Kode aset di folder
 * hanya dipakai untuk mencari asetnya.
 */
class AssetPhotoUploadController extends Controller
{
    /** Sama dengan batas di form tambah/edit aset. */
    public const MAX_PHOTOS = 6;
    public const MAX_KB = 5120;
    public const MAX_FILES_PER_REQUEST = 10;

    public function index(): View
    {
        return view('dashboard.asset.photo-upload', [
            'maxPhotos' => self::MAX_PHOTOS,
            'maxMb' => (int) (self::MAX_KB / 1024),
            'storageUsed' => CompanyStorage::usedBytes(Auth::user()->company_id),
            'storageLimit' => CompanyStorage::limitBytes(Auth::user()->company_id),
        ]);
    }

    /**
     * Pratinjau sebelum upload: cocokkan kode aset dari nama folder dengan data aset.
     * Input: codes = [{code, files}] ; Output per kode: ditemukan?, nama, slot tersisa.
     */
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            'codes' => ['required', 'array', 'max:5000'],
            'codes.*.code' => ['required', 'string', 'max:50'],
            'codes.*.files' => ['required', 'integer', 'min:1'],
        ]);

        $assets = $this->assetsByCode(collect($data['codes'])->pluck('code')->all());

        $rows = collect($data['codes'])->map(function ($row) use ($assets) {
            $asset = $assets->get(Str::upper($row['code']));

            if (!$asset) {
                return ['code' => $row['code'], 'status' => 'not_found', 'message' => __('Kode aset tidak ditemukan.')];
            }
            if ($asset->isDisposed()) {
                return ['code' => $row['code'], 'status' => 'disposed', 'name' => $asset->asset_name, 'message' => __('Aset sudah dihapuskan.')];
            }

            $slots = max(0, self::MAX_PHOTOS - (int) $asset->photos_count);

            return [
                'code' => $asset->asset_code,
                'status' => $slots === 0 ? 'full' : ($slots < $row['files'] ? 'partial' : 'ok'),
                'name' => $asset->asset_name,
                'existing' => (int) $asset->photos_count,
                'slots' => $slots,
                'url' => route('assets.show', encryptId($asset->id)),
                'message' => $slots === 0
                    ? __('Foto aset ini sudah :p1 (maksimal).', ['p1' => self::MAX_PHOTOS])
                    : ($slots < $row['files'] ? __('Hanya :p1 foto pertama yang akan diupload (maksimal :p2 per aset).', ['p1' => $slots, 'p2' => self::MAX_PHOTOS]) : null),
            ];
        })->values();

        return response()->json(['rows' => $rows]);
    }

    /**
     * Upload satu batch: photos[] berpasangan dengan codes[] (indeks sama).
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'photos' => ['required', 'array', 'max:' . self::MAX_FILES_PER_REQUEST],
            'codes' => ['required', 'array'],
            'codes.*' => ['required', 'string', 'max:50'],
        ]);

        $companyId = Auth::user()->company_id;
        $files = $request->file('photos', []);
        $codes = $request->input('codes', []);
        $assets = $this->assetsByCode($codes);
        $results = [];

        // Kuota storage dicek per batch (sama seperti form aset).
        $storage = CompanyStorage::checkUpload($companyId, $files);
        if (!$storage['allowed']) {
            return response()->json(['success' => false, 'storage_full' => true, 'message' => __($storage['message'])], 422);
        }

        $companyCode = Auth::user()->company?->company_code;
        $datePath = now()->format('Y/m/d');

        foreach ($files as $i => $file) {
            $code = Str::upper(trim((string) ($codes[$i] ?? '')));
            $name = $file instanceof UploadedFile ? $file->getClientOriginalName() : '';
            $fail = function (string $msg) use (&$results, $i, $code, $name) {
                $results[] = ['index' => $i, 'code' => $code, 'file' => $name, 'ok' => false, 'message' => $msg];
            };

            if (!$file instanceof UploadedFile || !$file->isValid()) {
                $fail(__('File gagal diterima server.'));
                continue;
            }

            $v = Validator::make(['photo' => $file], ['photo' => ['file', 'max:' . self::MAX_KB, 'mimes:jpg,jpeg,png']]);
            if ($v->fails()) {
                $fail($file->getSize() > self::MAX_KB * 1024
                    ? __('Ukuran setiap foto maksimal 5 MB.')
                    : __('Format foto harus JPG atau PNG.'));
                continue;
            }

            $asset = $assets->get($code);
            if (!$asset) {
                $fail(__('Kode aset tidak ditemukan.'));
                continue;
            }
            if ($asset->isDisposed()) {
                $fail(__('Aset sudah dihapuskan.'));
                continue;
            }
            if ((int) $asset->photos_count >= self::MAX_PHOTOS) {
                $fail(__('Foto aset ini sudah :p1 (maksimal).', ['p1' => self::MAX_PHOTOS]));
                continue;
            }

            $extension = strtolower($file->getClientOriginalExtension());
            $extension = in_array($extension, ['jpg', 'jpeg', 'png'], true) ? $extension : 'jpg';
            $filename = $asset->asset_code . '-' . Str::uuid() . '.' . $extension;
            $relativeDir = 'documents/' . $companyCode . '/assets/img/' . $datePath;
            $destination = storage_path('app/public/' . $relativeDir);

            if (!is_dir($destination)) {
                mkdir($destination, 0755, true);
            }

            $file->move($destination, $filename);

            AssetPhoto::create([
                'asset_id' => $asset->id,
                'file_path' => $relativeDir . '/' . $filename,
                'original_name' => Str::limit($name, 250, ''),
                'sort_order' => (int) $asset->max_sort + 1,
            ]);

            // Perbarui hitungan di memori untuk file berikutnya dalam batch yang sama.
            $asset->photos_count = (int) $asset->photos_count + 1;
            $asset->max_sort = (int) $asset->max_sort + 1;

            $results[] = ['index' => $i, 'code' => $asset->asset_code, 'file' => $name, 'ok' => true];
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    /**
     * Aset milik PT (dan cabang yang boleh diakses user, lewat BranchScope) berdasarkan kode.
     *
     * @return \Illuminate\Support\Collection<string, Asset>
     */
    private function assetsByCode(array $codes)
    {
        $codes = collect($codes)->map(fn ($c) => Str::upper(trim((string) $c)))->filter()->unique()->values();

        if ($codes->isEmpty()) {
            return collect();
        }

        return Asset::query()
            ->where('company_id', Auth::user()->company_id)
            ->whereIn('asset_code', $codes)
            ->withCount('photos')
            ->withMax('photos as max_sort', 'sort_order')
            ->get()
            ->keyBy(fn ($a) => Str::upper($a->asset_code));
    }
}
