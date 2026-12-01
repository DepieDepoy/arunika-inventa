<?php

namespace App\Console\Commands;

use App\Services\Maintenance\MaintenanceConfirmationService;
use Illuminate\Console\Command;

/**
 * Hasil perbaikan yang tidak dikonfirmasi pelapor sampai batas waktu
 * (Profil Perusahaan → "batas konfirmasi") dianggap sesuai.
 */
class AutoConfirmMaintenance extends Command
{
    protected $signature = 'maintenance:auto-confirm';

    protected $description = 'Konfirmasi otomatis hasil perbaikan yang melewati batas konfirmasi pelapor';

    public function handle(MaintenanceConfirmationService $confirmations): int
    {
        $count = $confirmations->autoConfirmOverdue();
        $this->info("{$count} request dikonfirmasi otomatis.");

        return self::SUCCESS;
    }
}
