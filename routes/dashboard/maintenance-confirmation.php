<?php

use App\Http\Controllers\Dashboard\MaintenanceConfirmationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| KONFIRMASI PELAPOR (fitur paket maintenance_confirmation)
|--------------------------------------------------------------------------
| Tanpa permission khusus: hanya pelapor request yang bisa mengonfirmasi
| (dicek di service).
*/

Route::prefix('dashboard/maintenance-confirmations')
    ->middleware(['auth', 'subscription.access', 'feature:maintenance_confirmation'])
    ->name('maintenance.confirmations.')
    ->group(function () {
        Route::get('/', [MaintenanceConfirmationController::class, 'index'])->name('index');

        Route::post('/{maintenanceRequest}/confirm', [MaintenanceConfirmationController::class, 'confirm'])
            ->whereNumber('maintenanceRequest')->name('confirm');
        Route::post('/{maintenanceRequest}/reject', [MaintenanceConfirmationController::class, 'reject'])
            ->whereNumber('maintenanceRequest')->name('reject');
    });
