<?php

use App\Http\Controllers\Dashboard\AssetRequestController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PERMINTAAN ASET
|--------------------------------------------------------------------------
| Keputusan (setujui/tolak) terbuka untuk user login; haknya dicek di service:
| penyetuju tahap berjalan (berjenjang) atau pemilik asset.request_approve.
*/

Route::prefix('dashboard/asset-requests')
    ->middleware(['auth', 'subscription.access'])
    ->name('asset-requests.')
    ->group(function () {
        Route::get('/', [AssetRequestController::class, 'index'])
            ->middleware('permission:asset.request|asset.request_approve|asset.create')
            ->name('index');
        Route::get('/create', [AssetRequestController::class, 'create'])
            ->middleware(['permission:asset.request', 'subscription.active'])
            ->name('create');
        Route::post('/', [AssetRequestController::class, 'store'])
            ->middleware(['permission:asset.request', 'subscription.active'])
            ->name('store');

        Route::middleware('subscription.active')->group(function () {
            Route::post('/{assetRequest}/approve', [AssetRequestController::class, 'approve'])->whereNumber('assetRequest')->name('approve');
            Route::post('/{assetRequest}/reject', [AssetRequestController::class, 'reject'])->whereNumber('assetRequest')->name('reject');
            Route::post('/{assetRequest}/withdraw', [AssetRequestController::class, 'withdraw'])->whereNumber('assetRequest')->name('withdraw');
            Route::post('/{assetRequest}/close', [AssetRequestController::class, 'close'])->whereNumber('assetRequest')->name('close');
        });
    });
