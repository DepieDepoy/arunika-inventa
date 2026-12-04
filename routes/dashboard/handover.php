<?php

use App\Http\Controllers\Dashboard\HandoverController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| BAST — BERITA ACARA SERAH TERIMA (fitur paket handover_document)
|--------------------------------------------------------------------------
| Semua user login: BAST miliknya (Pihak I / II). Pengelola aset: semua di cakupannya.
*/

Route::prefix('dashboard/handovers')
    ->middleware(['auth', 'subscription.access', 'feature:handover_document'])
    ->name('handovers.')
    ->group(function () {
        Route::get('/', [HandoverController::class, 'index'])->name('index');
        Route::get('/{document}/print', [HandoverController::class, 'print'])->whereNumber('document')->name('print');
        Route::post('/{document}/confirm', [HandoverController::class, 'confirm'])->whereNumber('document')->name('confirm');
    });

// Cetak BAST dari aplikasi mobile (tautan bertanda tangan 30 menit dari API, tanpa login web).
Route::get('/bast/{document}/print', [HandoverController::class, 'signedPrint'])
    ->whereNumber('document')
    ->middleware(['signed', 'throttle:30,1'])
    ->name('handovers.signed-print');
