<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FrameController;
use App\Http\Controllers\Admin\GalleryController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\VoucherController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin routes
|--------------------------------------------------------------------------
|
| Loaded from bootstrap/app.php behind the "web" + "admin" middleware, with
| the /admin prefix and the "admin." name prefix. Login lives in routes/web.php
| because it must stay reachable for guests.
|
*/

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::post('logout', [AuthController::class, 'logout'])->name('logout');

// Frames: upload an overlay, verify its slots, activate, reorder, delete.
Route::get('frames', [FrameController::class, 'index'])->name('frames.index');
Route::post('frames', [FrameController::class, 'store'])->name('frames.store');
Route::post('frames/reorder', [FrameController::class, 'reorder'])->name('frames.reorder');
Route::patch('frames/{frame}/active', [FrameController::class, 'updateActive'])->name('frames.active');
Route::delete('frames/{frame}', [FrameController::class, 'destroy'])->name('frames.destroy');

// Gallery: paginated sessions, private asset streaming and deletion.
Route::get('gallery', [GalleryController::class, 'index'])->name('gallery.index');
Route::delete('gallery', [GalleryController::class, 'destroyMany'])->name('gallery.destroy-many');
Route::get('gallery/{session}', [GalleryController::class, 'show'])->name('gallery.show');
Route::get('gallery/{session}/thumbnail', [GalleryController::class, 'thumbnail'])->name('gallery.thumbnail');
Route::get('gallery/{session}/photo', [GalleryController::class, 'photo'])->name('gallery.photo');
Route::get('gallery/{session}/video', [GalleryController::class, 'video'])->name('gallery.video');
Route::get('gallery/{session}/download', [GalleryController::class, 'download'])->name('gallery.download');
Route::delete('gallery/{session}', [GalleryController::class, 'destroy'])->name('gallery.destroy');

// Settings (singleton form).
Route::get('settings', [SettingsController::class, 'edit'])->name('settings.index');
Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

// Vouchers: generate, list, print and delete unused codes.
Route::get('vouchers', [VoucherController::class, 'index'])->name('vouchers.index');
Route::post('vouchers', [VoucherController::class, 'store'])->name('vouchers.store');
Route::get('vouchers/print', [VoucherController::class, 'print'])->name('vouchers.print');
Route::delete('vouchers', [VoucherController::class, 'destroyMany'])->name('vouchers.destroy-many');
Route::delete('vouchers/{voucher}', [VoucherController::class, 'destroy'])->name('vouchers.destroy');
