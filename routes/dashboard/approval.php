<?php

use App\Http\Controllers\Dashboard\ApprovalController;
use App\Http\Controllers\Dashboard\AssetDisposalController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PERSETUJUAN (approval berjenjang)
|--------------------------------------------------------------------------
| Terbuka untuk semua user login. Hak memutuskan dicek di service:
|  - approval berjenjang → hanya penyetuju tahap yang sedang berjalan
|  - approval biasa      → hanya pemilik hak asset.dispose_approve
*/

Route::prefix('dashboard')
    ->middleware(['auth', 'subscription.access'])
    ->group(function () {
        Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');

        Route::post('/approvals/disposal/{disposalRequest}/approve', [AssetDisposalController::class, 'approve'])
            ->whereNumber('disposalRequest')
            ->middleware('subscription.active')
            ->name('approvals.disposal.approve');

        Route::post('/approvals/disposal/{disposalRequest}/reject', [AssetDisposalController::class, 'reject'])
            ->whereNumber('disposalRequest')
            ->middleware('subscription.active')
            ->name('approvals.disposal.reject');
    });
