<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\ChecklistTemplate;
use App\Models\SubCategory;
use App\Services\Maintenance\ChecklistService;
use App\Support\PlanFeatures;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Contoh template checklist (AC Split & Kendaraan/Mobil) untuk setiap perusahaan
 * yang paketnya memuat fitur checklist (Enterprise).
 *
 * Aman dijalankan berulang: template dengan nama sama tidak dibuat dua kali.
 * Template otomatis dipasang ke subkategori/kategori yang namanya cocok
 * (mis. "AC", "Air Conditioner" / "Mobil", "Kendaraan"); bila tidak ada,
 * admin tinggal memilih kategorinya di menu Template Checklist.
 *
 *   php artisan db:seed --class=ChecklistTemplateSeeder
 */
class ChecklistTemplateSeeder extends Seeder
{
    /** Kunci contoh => kata kunci nama subkategori / kategori. */
    private const EXAMPLES = [
        'ac' => ['AC', 'Air Condition', 'Pendingin'],
        'vehicle' => ['Mobil', 'Kendaraan', 'Vehicle', 'Car'],
    ];

    public function run(): void
    {
        $service = app(ChecklistService::class);
        PlanFeatures::flush();
        $installed = 0;

        foreach (DB::table('companies')->where('status', 1)->pluck('id') as $companyId) {
            if (!PlanFeatures::has((int) $companyId, PlanFeatures::MAINTENANCE_CHECKLIST)) {
                continue;
            }

            foreach (self::EXAMPLES as $key => $keywords) {
                $name = ChecklistService::STARTERS[$key][0];
                if (ChecklistTemplate::query()->where('company_id', $companyId)->where('name', $name)->exists()) {
                    continue;
                }

                $template = $service->installStarter((int) $companyId, $key, null);
                $this->attachTargets($template, (int) $companyId, $keywords);
                $installed++;
            }
        }

        $this->command?->info("Contoh checklist dipasang: {$installed} template.");
    }

    private function attachTargets(ChecklistTemplate $template, int $companyId, array $keywords): void
    {
        $match = function ($query, string $column) use ($keywords) {
            $query->where(function ($w) use ($keywords, $column) {
                foreach ($keywords as $word) {
                    // "AC" dicocokkan sebagai kata utuh agar tidak mengenai "Accessories".
                    if (mb_strlen($word) <= 2) {
                        $w->orWhere($column, $word)->orWhere($column, 'like', $word . ' %')->orWhere($column, 'like', '% ' . $word)->orWhere($column, 'like', '% ' . $word . ' %');
                    } else {
                        $w->orWhere($column, 'like', '%' . $word . '%');
                    }
                }
            });
        };

        $subs = SubCategory::query()->where('company_id', $companyId)->tap(fn ($q) => $match($q, 'sub_category_name'))->get(['id', 'category_id']);
        foreach ($subs as $sub) {
            $template->targets()->create(['category_id' => $sub->category_id, 'sub_category_id' => $sub->id]);
        }

        if ($subs->isEmpty()) {
            foreach (Category::query()->where('company_id', $companyId)->tap(fn ($q) => $match($q, 'category_name'))->pluck('id') as $categoryId) {
                $template->targets()->create(['category_id' => $categoryId]);
            }
        }
    }
}
