<?php

use App\Http\Controllers\Dashboard\OrganizationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| STRUKTUR ORGANISASI (fitur paket org_structure)
|--------------------------------------------------------------------------
*/

Route::prefix('dashboard/organization')
    ->middleware(['auth', 'subscription.access', 'permission:user.organization', 'feature:org_structure'])
    ->name('organization.')
    ->group(function () {
        Route::get('/', [OrganizationController::class, 'index'])->name('index');
        Route::get('/import/template', [OrganizationController::class, 'template'])->name('import.template');
        Route::get('/users/search', [OrganizationController::class, 'searchUsers'])->name('users.search');

        Route::middleware('subscription.active')->group(function () {
            Route::post('/levels', [OrganizationController::class, 'storeLevel'])->name('levels.store');
            Route::post('/levels/template', [OrganizationController::class, 'applyTemplate'])->name('levels.template');
            Route::post('/levels/reorder', [OrganizationController::class, 'reorderLevels'])->name('levels.reorder');
            Route::post('/levels/{level}', [OrganizationController::class, 'updateLevel'])->whereNumber('level')->name('levels.update');
            Route::post('/levels/{level}/move', [OrganizationController::class, 'moveLevel'])->whereNumber('level')->name('levels.move');
            Route::delete('/levels/{level}', [OrganizationController::class, 'destroyLevel'])->whereNumber('level')->name('levels.destroy');

            Route::post('/departments', [OrganizationController::class, 'storeDepartment'])->name('departments.store');
            Route::post('/departments/{department}', [OrganizationController::class, 'updateDepartment'])->whereNumber('department')->name('departments.update');
            Route::delete('/departments/{department}', [OrganizationController::class, 'destroyDepartment'])->whereNumber('department')->name('departments.destroy');

            Route::post('/members/{user}', [OrganizationController::class, 'updateMember'])->whereNumber('user')->name('members.update');

            Route::post('/rules', [OrganizationController::class, 'updateRules'])->name('rules.update');

            Route::post('/import/preview', [OrganizationController::class, 'previewImport'])->name('import.preview');
            Route::post('/import/apply', [OrganizationController::class, 'applyImport'])->name('import.apply');
        });
    });
