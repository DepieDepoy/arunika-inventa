<?php

use App\Http\Controllers\Landing\AccountDeletionController;
use App\Http\Controllers\Landing\EventRegistrationController;
use App\Http\Controllers\Landing\LandingController;
use App\Http\Controllers\Landing\LegalController;
use App\Http\Controllers\Landing\SitemapController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| HALAMAN PUBLIK (landing, legal, hapus akun)
|--------------------------------------------------------------------------
| Bahasa Indonesia di /, English di /en.
*/

// Landing page.
Route::get('/', LandingController::class)->middleware('track:landing')->name('landing');
Route::get('/en', LandingController::class)->defaults('locale', 'en')->middleware('track:landing')->name('landing.en');

// Registrasi pengunjung booth event (mis. HR Expo). Event dibuka/ditutup dari Backoffice > Event.
Route::get('/event', [EventRegistrationController::class, 'show'])->name('event.show');
Route::post('/event', [EventRegistrationController::class, 'store'])->middleware('throttle:event-register')->name('event.store');
Route::get('/event/tiket/{token}', [EventRegistrationController::class, 'ticket'])->where('token', '[A-Za-z0-9]{20,40}')->middleware('throttle:60,1')->name('event.ticket');
Route::get('/en/event/ticket/{token}', [EventRegistrationController::class, 'ticket'])->where('token', '[A-Za-z0-9]{20,40}')->middleware('throttle:60,1')->defaults('locale', 'en')->name('event.ticket.en');
Route::get('/en/event', [EventRegistrationController::class, 'show'])->defaults('locale', 'en')->name('event.show.en');
Route::post('/en/event', [EventRegistrationController::class, 'store'])->defaults('locale', 'en')->middleware('throttle:event-register')->name('event.store.en');

// QR Keluhan (fitur Enterprise): form publik per titik QR & cek status laporan.
Route::get('/lapor/tiket/{token}', [\App\Http\Controllers\Landing\ComplaintController::class, 'track'])
    ->where('token', '[a-z0-9]{40}')->middleware('throttle:60,1')->name('complaints.public.track');
Route::get('/lapor/{token}', [\App\Http\Controllers\Landing\ComplaintController::class, 'show'])
    ->where('token', '[a-z0-9]{20,40}')->middleware('throttle:60,1')->name('complaints.public.show');
Route::post('/lapor/{token}', [\App\Http\Controllers\Landing\ComplaintController::class, 'store'])
    ->where('token', '[a-z0-9]{20,40}')->middleware('throttle:complaint-report')->name('complaints.public.store');

// Sitemap untuk Google Search Console / Bing Webmaster.
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// Kebijakan Privasi & Syarat Layanan (wajib untuk Play Store / App Store).
Route::get('/kebijakan-privasi', LegalController::class)->defaults('page', 'privacy')->name('legal.privacy');
Route::get('/syarat-layanan', LegalController::class)->defaults('page', 'terms')->name('legal.terms');
Route::get('/en/privacy-policy', LegalController::class)->defaults('page', 'privacy')->defaults('locale', 'en')->name('legal.privacy.en');
Route::get('/en/terms-of-service', LegalController::class)->defaults('page', 'terms')->defaults('locale', 'en')->name('legal.terms.en');

// Permintaan hapus akun & data (URL untuk Google Play "Data deletion").
Route::get('/hapus-akun', [AccountDeletionController::class, 'create'])->name('account-deletion.create');
Route::post('/hapus-akun', [AccountDeletionController::class, 'store'])->middleware('throttle:5,10')->name('account-deletion.store');
Route::get('/en/delete-account', [AccountDeletionController::class, 'create'])->defaults('locale', 'en')->name('account-deletion.create.en');
