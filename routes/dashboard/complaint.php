<?php

use App\Http\Controllers\Dashboard\ComplaintController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| QR KELUHAN (fitur paket public_complaint)
|--------------------------------------------------------------------------
| Laporan publik masuk per cabang; data mengikuti cakupan cabang / PT user.
*/

Route::prefix('dashboard/complaints')
    ->middleware(['auth', 'subscription.access', 'feature:public_complaint'])
    ->name('complaints.')
    ->group(function () {
        Route::get('/', [ComplaintController::class, 'index'])->middleware('permission:complaint.view|complaint.manage')->name('index');
        Route::post('/{complaint}', [ComplaintController::class, 'update'])->whereNumber('complaint')
            ->middleware(['permission:complaint.view', 'subscription.active'])->name('update');

        Route::middleware('permission:complaint.manage')->prefix('points')->name('points.')->group(function () {
            Route::get('/', [ComplaintController::class, 'points'])->name('index');
            Route::get('/{point}/print', [ComplaintController::class, 'printPoint'])->whereNumber('point')->name('print');
            Route::middleware('subscription.active')->group(function () {
                Route::post('/', [ComplaintController::class, 'storePoint'])->name('store');
                Route::post('/{point}/toggle', [ComplaintController::class, 'togglePoint'])->whereNumber('point')->name('toggle');
            });
        });
    });
