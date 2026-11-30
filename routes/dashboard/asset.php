<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Dashboard\AssetController;
use App\Http\Controllers\Dashboard\AssetAssignmentController;
use App\Http\Controllers\Dashboard\AssetDisposalController;
use App\Http\Controllers\Dashboard\AssetLocationController;
use App\Http\Controllers\Dashboard\AssetPhotoUploadController;

Route::prefix('dashboard')
    ->middleware(['auth', 'subscription.access'])
    ->group(function () {

        // =====================================================
        // ASSET
        // =====================================================

        // View Asset
        Route::get('/assets', [AssetController::class, 'index'])
            ->middleware('permission:asset.view')
            ->name('assets.index');


        // Create Asset - Form
        Route::get('/assets/create', [AssetController::class, 'create'])
            ->middleware([
                'permission:asset.create',
                'subscription.active'
            ])
            ->name('assets.create');


        // Pilihan penanggung jawab (Select2 AJAX) — hanya user di cabang aset.
        Route::get('/assets/responsible-options', [AssetController::class, 'responsibleOptions'])
            ->middleware('permission:asset.create|asset.edit')
            ->name('assets.responsible-options');


        // Store Asset
        Route::post('/assets/store', [AssetController::class, 'store'])
            ->middleware([
                'permission:asset.create',
                'subscription.active'
            ])
            ->name('assets.store');


        // Edit Asset - Form
        Route::get('/assets/edit/{id}', [AssetController::class, 'edit'])
            ->middleware([
                'permission:asset.edit',
                'subscription.active'
            ])
            ->name('assets.edit');


        // Update Asset
        Route::post('/assets/update', [AssetController::class, 'update'])
            ->middleware([
                'permission:asset.edit',
                'subscription.active'
            ])
            ->name('assets.update');


        // View Asset Detail
        Route::get('/assets/view/{id}', [AssetController::class, 'show'])
            ->middleware([
                'permission:asset.view',
                'subscription.active'
            ])
            ->name('assets.show');


        // Delete Asset
        Route::delete('/assets/delete/{id}', [AssetController::class, 'destroy'])
            ->middleware([
                'permission:asset.delete',
                'subscription.active'
            ])
            ->name('assets.destroy');


        // DataTable Asset
        Route::get('/assets/data', [AssetController::class, 'data'])
            ->middleware('permission:asset.view')
            ->name('assets.data');


        // =====================================================
        // QR CODE
        // =====================================================

        // Generate QR Asset
        Route::get('/assets/qr/{id}', [AssetController::class, 'qr'])
            ->middleware([
                'permission:asset.print_qr',
                'subscription.active'
            ])
            ->name('assets.qr');


        // Print QR Multiple Asset
        Route::post('/assets/print-qr', [AssetController::class, 'printQr'])
            ->middleware([
                'permission:asset.print_qr',
                'subscription.active'
            ])
            ->name('assets.print-qr');


        // =====================================================
        // EXPORT
        // =====================================================

        // Export Asset
        Route::get('/assets/export', [AssetController::class, 'export'])
            ->middleware([
                'permission:asset.export',
                'subscription.active'
            ])
            ->name('assets.export');


        // =====================================================
        // UPLOAD FOTO MASSAL (folder per kode aset)
        // =====================================================

        Route::get('/assets/photo-upload', [AssetPhotoUploadController::class, 'index'])
            ->middleware(['permission:asset.import', 'subscription.active'])
            ->name('assets.photo-upload');

        Route::post('/assets/photo-upload/check', [AssetPhotoUploadController::class, 'check'])
            ->middleware(['permission:asset.import', 'subscription.active'])
            ->name('assets.photo-upload.check');

        Route::post('/assets/photo-upload', [AssetPhotoUploadController::class, 'store'])
            ->middleware(['permission:asset.import', 'subscription.active'])
            ->name('assets.photo-upload.store');


        // =====================================================
        // IMPORT
        // =====================================================

        // Import Asset - Form
        Route::get('/assets/import', [AssetController::class, 'import'])
            ->middleware([
                'permission:asset.import',
                'subscription.active'
            ])
            ->name('assets.import');


        // Import Preview
        Route::post('/assets/import/preview', [AssetController::class, 'previewImport'])
            ->middleware([
                'permission:asset.import',
                'subscription.active'
            ])
            ->name('assets.import.preview');


        // Import Store
        Route::post('/assets/import/store', [AssetController::class, 'importStore'])
            ->middleware([
                'permission:asset.import',
                'subscription.active'
            ])
            ->name('assets.import.store');


        // Download Import Template
        Route::get('/assets/import/template', [AssetController::class, 'downloadImportTemplate'])
            ->middleware([
                'permission:asset.import',
                'subscription.active'
            ])
            ->name('assets.import.template');


        // Import History
        Route::get('/assets/import/history', [AssetController::class, 'importHistory'])
            ->middleware([
                'permission:asset.import',
                'subscription.active'
            ])
            ->name('assets.import.history');


        // Import History Progress
        Route::get('/assets/import/history/progress', [AssetController::class, 'importHistoryProgress'])
            ->middleware([
                'permission:asset.import',
                'subscription.active'
            ])
            ->name('assets.import.history.progress');

        
        /*
        |--------------------------------------------------------------------------
        | Asset Assignment
        |--------------------------------------------------------------------------
        */

        Route::prefix('assets/{id}/assignment')
            ->name('assets.assignment.')
            ->middleware('permission:asset.edit')
            ->group(function () {

                // Assignment Page
                Route::get('/', [
                    AssetAssignmentController::class,
                    'index'
                ])->name('index');


                // AJAX User Autocomplete
                Route::get('/users', [
                    AssetAssignmentController::class,
                    'users'
                ])->name('users');


                // Assign / Transfer Asset
                Route::post('/assign', [
                    AssetAssignmentController::class,
                    'assign'
                ])->name('assign');


                // Return Asset
                Route::post('/return', [
                    AssetAssignmentController::class,
                    'returnAsset'
                ])->name('return');

            });


        /*
        |--------------------------------------------------------------------------
        | Pindah Lokasi
        |--------------------------------------------------------------------------
        */

        Route::post('/assets/{id}/location', [AssetLocationController::class, 'store'])
            ->middleware(['permission:asset.move', 'subscription.active'])
            ->name('assets.location.move');


        /*
        |--------------------------------------------------------------------------
        | Penghapusan Aset (disposal)
        |--------------------------------------------------------------------------
        */

        Route::get('/asset-disposals', [AssetDisposalController::class, 'index'])
            ->middleware('permission:asset.dispose|asset.dispose_approve')
            ->name('assets.disposals.index');

        // Pengajuan penghapusan (bila approval diaktifkan di Profil Perusahaan).
        Route::get('/asset-disposals/requests', [AssetDisposalController::class, 'requests'])
            ->middleware('permission:asset.dispose|asset.dispose_approve')
            ->name('assets.disposals.requests');

        Route::post('/asset-disposals/requests/{disposalRequest}/approve', [AssetDisposalController::class, 'approve'])
            ->whereNumber('disposalRequest')
            ->middleware(['permission:asset.dispose_approve', 'subscription.active'])
            ->name('assets.disposals.requests.approve');

        Route::post('/asset-disposals/requests/{disposalRequest}/reject', [AssetDisposalController::class, 'reject'])
            ->whereNumber('disposalRequest')
            ->middleware(['permission:asset.dispose_approve', 'subscription.active'])
            ->name('assets.disposals.requests.reject');

        Route::post('/asset-disposals/requests/{disposalRequest}/withdraw', [AssetDisposalController::class, 'withdraw'])
            ->whereNumber('disposalRequest')
            ->middleware(['permission:asset.dispose', 'subscription.active'])
            ->name('assets.disposals.requests.withdraw');

        Route::get('/asset-disposals/export', [AssetDisposalController::class, 'export'])
            ->middleware('permission:asset.dispose')
            ->name('assets.disposals.export');

        Route::get('/asset-disposals/assets', [AssetDisposalController::class, 'candidates'])
            ->middleware('permission:asset.dispose')
            ->name('assets.disposals.candidates');

        Route::post('/asset-disposals/{disposal}/cancel', [AssetDisposalController::class, 'cancel'])
            ->whereNumber('disposal')
            ->middleware(['permission:asset.dispose', 'subscription.active'])
            ->name('assets.disposals.cancel');

        Route::get('/assets/{id}/dispose/preview', [AssetDisposalController::class, 'preview'])
            ->middleware('permission:asset.dispose')
            ->name('assets.dispose.preview');

        Route::post('/assets/{id}/dispose', [AssetDisposalController::class, 'store'])
            ->middleware(['permission:asset.dispose', 'subscription.active'])
            ->name('assets.dispose');

    });
