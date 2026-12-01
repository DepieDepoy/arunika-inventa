<?php

namespace App\Services\Maintenance;

use App\Models\Asset;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use App\Models\MaintenanceChecklist;
use App\Models\User;
use App\Support\PlanFeatures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checklist maintenance: memilih template untuk aset, memeriksa isian teknisi,
 * dan menyimpan hasilnya (salinan butir) bersama data maintenance.
 */
class ChecklistService
{
    /**
     * Template contoh yang bisa dipasang perusahaan lalu diedit.
     * Butir: [label, tipe, satuan, min, maks, wajib, keterangan]
     */
    public const STARTERS = [
        'ac' => ['Checklist AC Split', 'Perawatan rutin AC split / cassette', [
            ['Filter udara dibersihkan', 'ok', null, null, null, true, null],
            ['Evaporator (unit dalam) bersih', 'ok', null, null, null, true, null],
            ['Saluran pembuangan (drain) lancar', 'ok', null, null, null, true, null],
            ['Kondensor (unit luar) bersih', 'ok', null, null, null, true, null],
            ['Tekanan freon', 'number', 'psi', null, null, true, 'R22: 60–80 psi · R32/R410A: 110–140 psi'],
            ['Arus listrik kompresor', 'number', 'A', null, null, false, 'Bandingkan dengan nameplate'],
            ['Suhu udara keluar', 'number', '°C', 14, 20, true, null],
            ['Tidak ada bunyi / getaran tidak normal', 'ok', null, null, null, true, null],
            ['Foto sebelum', 'photo', null, null, null, true, null],
            ['Foto sesudah', 'photo', null, null, null, true, null],
            ['Catatan teknisi', 'text', null, null, null, false, null],
        ]],
        'vehicle' => ['Checklist Kendaraan (Mobil)', 'Servis / pemeriksaan berkala kendaraan roda 4', [
            ['Kilometer saat servis', 'number', 'km', null, null, true, null],
            ['Oli mesin', 'ok', null, null, null, true, 'Level & warna'],
            ['Air radiator', 'ok', null, null, null, true, null],
            ['Minyak rem', 'ok', null, null, null, true, null],
            ['Aki', 'ok', null, null, null, true, null],
            ['Tekanan ban', 'number', 'psi', 30, 36, true, null],
            ['Rem berfungsi baik', 'ok', null, null, null, true, null],
            ['Lampu (depan, rem, sein)', 'ok', null, null, null, true, null],
            ['Wiper & klakson', 'ok', null, null, null, true, null],
            ['Foto odometer', 'photo', null, null, null, true, null],
            ['Catatan teknisi', 'text', null, null, null, false, null],
        ]],
        'genset' => ['Checklist Genset', 'Pemeriksaan & uji jalan genset', [
            ['Level solar', 'number', '%', 25, 100, true, null],
            ['Oli mesin', 'ok', null, null, null, true, null],
            ['Air radiator', 'ok', null, null, null, true, null],
            ['Tegangan aki', 'number', 'V', 12, 14.5, true, null],
            ['Uji jalan 15 menit tanpa masalah', 'ok', null, null, null, true, null],
            ['Tegangan output', 'number', 'V', 210, 240, true, null],
            ['Frekuensi', 'number', 'Hz', 49, 51, true, null],
            ['Jam operasi (hour meter)', 'number', 'jam', null, null, true, null],
            ['Foto panel', 'photo', null, null, null, true, null],
            ['Catatan teknisi', 'text', null, null, null, false, null],
        ]],
        'apar' => ['Checklist APAR', 'Pemeriksaan alat pemadam api ringan', [
            ['Jarum tekanan di area hijau', 'ok', null, null, null, true, null],
            ['Segel & pin pengaman utuh', 'ok', null, null, null, true, null],
            ['Selang & nozzle baik', 'ok', null, null, null, true, null],
            ['Tabung tidak berkarat / penyok', 'ok', null, null, null, true, null],
            ['Masa berlaku isi masih aktif', 'yesno', null, null, null, true, null],
            ['Berat tabung', 'number', 'kg', null, null, false, null],
            ['Foto APAR', 'photo', null, null, null, true, null],
        ]],
        'computer' => ['Checklist Komputer / Laptop', 'Perawatan berkala perangkat komputer', [
            ['Menyala & berjalan normal', 'ok', null, null, null, true, null],
            ['Pembersihan fisik (debu, keyboard, layar)', 'ok', null, null, null, true, null],
            ['Kesehatan disk', 'ok', null, null, null, true, null],
            ['Kesehatan baterai (laptop)', 'number', '%', 60, 100, false, null],
            ['Suhu CPU saat beban', 'number', '°C', 30, 85, false, null],
            ['Update sistem & antivirus', 'yesno', null, null, null, true, null],
            ['Catatan teknisi', 'text', null, null, null, false, null],
        ]],
        'lamp' => ['Checklist Lampu Ruangan', 'Pemeriksaan kelompok lampu dalam satu ruangan', [
            ['Jumlah lampu menyala', 'number', 'unit', null, null, true, null],
            ['Jumlah lampu mati', 'number', 'unit', 0, 0, true, 'Lebih dari 0 = perlu penggantian'],
            ['Saklar & kabel aman', 'ok', null, null, null, true, null],
            ['Foto ruangan', 'photo', null, null, null, false, null],
        ]],
    ];

    /** Template aktif untuk aset: subkategori didahulukan, lalu kategori. */
    public function templateFor(?Asset $asset): ?ChecklistTemplate
    {
        if (!$asset || !PlanFeatures::has((int) $asset->company_id, PlanFeatures::MAINTENANCE_CHECKLIST)) {
            return null;
        }

        $base = ChecklistTemplate::query()
            ->where('company_id', $asset->company_id)
            ->where('is_active', true)
            ->with('items');

        if ($asset->sub_category_id) {
            $found = (clone $base)->whereHas('targets', fn ($q) => $q->where('sub_category_id', $asset->sub_category_id))->latest('id')->first();
            if ($found) {
                return $found;
            }
        }

        return $asset->category_id
            ? (clone $base)->whereHas('targets', fn ($q) => $q->whereNull('sub_category_id')->where('category_id', $asset->category_id))->latest('id')->first()
            : null;
    }

    public function installStarter(int $companyId, string $key, ?int $userId): ChecklistTemplate
    {
        [$name, $description, $items] = self::STARTERS[$key];

        $suffix = '';
        $n = 1;
        while (ChecklistTemplate::query()->where('company_id', $companyId)->where('name', $name . $suffix)->exists()) {
            $suffix = ' (' . (++$n) . ')';
        }

        $template = ChecklistTemplate::create([
            'company_id' => $companyId, 'name' => $name . $suffix, 'description' => $description, 'is_active' => true, 'created_by' => $userId,
        ]);

        foreach ($items as $i => [$label, $type, $unit, $min, $max, $required, $help]) {
            $template->items()->create(compact('label', 'type', 'unit', 'required', 'help') + ['sort_order' => $i + 1, 'min_value' => $min, 'max_value' => $max]);
        }

        return $template;
    }

    /**
     * Periksa isian. $values = [item_id => nilai], $photos = [item_id => UploadedFile].
     *
     * @return array<int, array{item: ChecklistTemplateItem, value: ?string, number: ?float, photo: ?UploadedFile, issue: bool}>
     */
    public function validateAnswers(ChecklistTemplate $template, array $values, array $photos): array
    {
        $rows = [];
        $errors = [];

        foreach ($template->items as $item) {
            $raw = $values[$item->id] ?? null;
            $raw = is_string($raw) ? trim($raw) : $raw;
            $photo = $photos[$item->id] ?? null;
            $photo = $photo instanceof UploadedFile ? $photo : null;
            $key = 'checklist.' . $item->id;
            $row = ['item' => $item, 'value' => null, 'number' => null, 'photo' => null, 'issue' => false];

            switch ($item->type) {
                case 'ok':
                case 'yesno':
                    $allowed = $item->type === 'ok' ? ['ok', 'not_ok'] : ['yes', 'no'];
                    if (in_array($raw, $allowed, true)) {
                        $row['value'] = $raw;
                        $row['issue'] = $raw === 'not_ok';
                    } elseif ($item->required) {
                        $errors[$key] = __('Checklist ":p1" wajib diisi.', ['p1' => $item->label]);
                    }
                    break;
                case 'number':
                    if ($raw !== null && $raw !== '') {
                        $num = str_replace(',', '.', (string) $raw);
                        if (!is_numeric($num)) {
                            $errors[$key] = __('Checklist ":p1" harus berupa angka.', ['p1' => $item->label]);
                            break;
                        }
                        $row['number'] = (float) $num;
                        $row['value'] = (string) $row['number'];
                        $row['issue'] = ($item->min_value !== null && $row['number'] < $item->min_value)
                            || ($item->max_value !== null && $row['number'] > $item->max_value);
                    } elseif ($item->required) {
                        $errors[$key] = __('Checklist ":p1" wajib diisi.', ['p1' => $item->label]);
                    }
                    break;
                case 'photo':
                    if ($photo) {
                        if (!in_array(strtolower($photo->getClientOriginalExtension()), ['jpg', 'jpeg', 'png'], true) || $photo->getSize() > 10 * 1024 * 1024) {
                            $errors[$key] = __('Foto ":p1" harus JPG/PNG maksimal 10 MB.', ['p1' => $item->label]);
                            break;
                        }
                        $row['photo'] = $photo;
                    } elseif ($item->required) {
                        $errors[$key] = __('Foto ":p1" wajib diunggah.', ['p1' => $item->label]);
                    }
                    break;
                default:
                    if ($raw !== null && $raw !== '') {
                        $row['value'] = Str::limit((string) $raw, 490, '');
                    } elseif ($item->required) {
                        $errors[$key] = __('Checklist ":p1" wajib diisi.', ['p1' => $item->label]);
                    }
            }

            $rows[] = $row;
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }

    /** Simpan hasil (panggil di dalam transaksi maintenance). */
    public function save(ChecklistTemplate $template, array $rows, array $context, User $by, string $folder): MaintenanceChecklist
    {
        $checklist = MaintenanceChecklist::create($context + [
            'company_id' => $by->company_id,
            'checklist_template_id' => $template->id,
            'template_name' => $template->name,
            'issues_count' => collect($rows)->where('issue', true)->count(),
            'filled_by' => $by->id,
        ]);

        foreach ($rows as $row) {
            $photoPath = null;
            if ($row['photo']) {
                $target = storage_path('app/public/' . $folder);
                if (!is_dir($target)) {
                    mkdir($target, 0755, true);
                }
                $name = Str::uuid() . '.' . strtolower($row['photo']->getClientOriginalExtension() ?: 'jpg');
                $row['photo']->move($target, $name);
                $photoPath = $folder . '/' . $name;
            }

            $checklist->answers()->create([
                'sort_order' => $row['item']->sort_order,
                'label' => $row['item']->label,
                'type' => $row['item']->type,
                'unit' => $row['item']->unit,
                'min_value' => $row['item']->min_value,
                'max_value' => $row['item']->max_value,
                'value' => $row['value'],
                'number_value' => $row['number'],
                'photo_path' => $photoPath,
                'is_issue' => $row['issue'],
            ]);
        }

        return $checklist;
    }

    /*
    |--------------------------------------------------------------------------
    | BENTUK JSON UNTUK API MOBILE (docs/api/MOBILE_API.md)
    |--------------------------------------------------------------------------
    */

    /** Template yang harus diisi teknisi saat Complete (null = tidak ada checklist). */
    public function presentTemplate(?ChecklistTemplate $template): ?array
    {
        if (!$template) {
            return null;
        }

        return [
            'id' => $template->id,
            'name' => $template->name,
            'description' => $template->description,
            'items' => $template->items->map(fn (ChecklistTemplateItem $item) => [
                'id' => $item->id,
                'label' => $item->label,
                // ok: "ok"/"not_ok" · yesno: "yes"/"no" · number · text · photo (file checklist_photo[id])
                'type' => $item->type,
                'unit' => $item->unit,
                'min_value' => $item->min_value !== null ? (float) $item->min_value : null,
                'max_value' => $item->max_value !== null ? (float) $item->max_value : null,
                'required' => (bool) $item->required,
                'help' => $item->help,
            ])->values()->all(),
        ];
    }

    /** Hasil checklist yang sudah diisi (salinan saat Complete). */
    public function presentResult(?MaintenanceChecklist $checklist): ?array
    {
        if (!$checklist) {
            return null;
        }

        $checklist->loadMissing('answers', 'filler:id,name');

        return [
            'template_name' => $checklist->template_name,
            'issues_count' => (int) $checklist->issues_count,
            'filled_by' => $checklist->filler?->name,
            'filled_at' => $checklist->created_at?->toIso8601String(),
            'answers' => $checklist->answers->map(fn ($a) => [
                'label' => $a->label,
                'type' => $a->type,
                'value' => $a->value,
                'display' => $a->display(),
                'unit' => $a->unit,
                'normal_range' => $a->rangeLabel(),
                'photo_url' => $a->photo_path ? asset('storage/' . $a->photo_path) : null,
                'is_issue' => (bool) $a->is_issue,
            ])->values()->all(),
        ];
    }
}
