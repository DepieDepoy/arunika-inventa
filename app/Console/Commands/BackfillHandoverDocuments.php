<?php

namespace App\Console\Commands;

use App\Services\Asset\HandoverService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * BAST untuk data sebelum fitur BAST diaktifkan: mutasi yang sudah diterima & aset
 * yang masih dipegang karyawan. Aman dijalankan berulang (yang sudah ada dilewati).
 *
 *   php artisan bast:backfill            semua perusahaan yang fitur BAST-nya aktif
 *   php artisan bast:backfill 12         hanya perusahaan id 12
 */
class BackfillHandoverDocuments extends Command
{
    protected $signature = 'bast:backfill {company? : ID perusahaan (kosong = semua yang fitur BAST aktif)}';

    protected $description = 'Buat BAST untuk mutasi & pemegang aset sebelum fitur BAST diaktifkan';

    public function handle(HandoverService $service): int
    {
        $ids = $this->argument('company')
            ? [(int) $this->argument('company')]
            : DB::table('companies')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $total = ['transfers' => 0, 'assignments' => 0];

        foreach ($ids as $companyId) {
            if (!$service->enabledFor($companyId)) {
                continue;
            }

            $done = $service->backfill($companyId);
            $total['transfers'] += $done['transfers'];
            $total['assignments'] += $done['assignments'];

            if ($done['transfers'] || $done['assignments']) {
                $name = DB::table('companies')->where('id', $companyId)->value('company_name');
                $this->line("#{$companyId} {$name}: {$done['transfers']} BAST mutasi, {$done['assignments']} BAST serah terima");
            }
        }

        $this->info("Selesai: {$total['transfers']} BAST mutasi & {$total['assignments']} BAST serah terima dibuat.");

        return self::SUCCESS;
    }
}
