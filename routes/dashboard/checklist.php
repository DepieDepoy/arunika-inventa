<?php

use App\Http\Controllers\Dashboard\ChecklistTemplateController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| TEMPLATE CHECKLIST MAINTENANCE (fitur paket maintenance_checklist)
|--------------------------------------------------------------------------
*/

Route::prefix('dashboard/maintenance-checklists')
    ->middleware(['auth', 'subscription.access', 'permission:maintenance.checklist', 'feature:maintenance_checklist'])
    ->name('checklists.')
    ->group(function () {
        Route::get('/', [ChecklistTemplateController::class, 'index'])->name('index');
        Route::get('/create', [ChecklistTemplateController::class, 'create'])->name('create');
        Route::get('/{template}/edit', [ChecklistTemplateController::class, 'edit'])->whereNumber('template')->name('edit');

        Route::middleware('subscription.active')->group(function () {
            Route::post('/', [ChecklistTemplateController::class, 'store'])->name('store');
            Route::post('/starter', [ChecklistTemplateController::class, 'installStarter'])->name('starter');
            Route::post('/{template}', [ChecklistTemplateController::class, 'update'])->whereNumber('template')->name('update');
            Route::delete('/{template}', [ChecklistTemplateController::class, 'destroy'])->whereNumber('template')->name('destroy');
        });
    });
