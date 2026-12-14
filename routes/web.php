<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\DownloadController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'booth.index')->name('booth.welcome');

Route::get('/d/{code}', [DownloadController::class, 'show'])->name('download.show');
Route::get('/d/{code}/photo/preview', [DownloadController::class, 'photoPreview'])->name('download.photo.preview');
Route::get('/d/{code}/photo', [DownloadController::class, 'photo'])->name('download.photo');
Route::get('/d/{code}/video', [DownloadController::class, 'video'])->name('download.video');

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:admin-login')
        ->name('login.store');

    Route::middleware('admin')->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');

        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::view('frames', 'admin.placeholder', [
            'title' => 'Frame',
            'description' => 'Kelola frame dan layout foto yang tampil di booth.',
        ])->name('frames.index');

        Route::view('gallery', 'admin.placeholder', [
            'title' => 'Galeri',
            'description' => 'Telusuri hasil sesi photobooth yang tersimpan.',
        ])->name('gallery.index');

        Route::view('vouchers', 'admin.placeholder', [
            'title' => 'Voucher',
            'description' => 'Buat dan pantau kode voucher untuk sesi gratis.',
        ])->name('vouchers.index');

        Route::view('settings', 'admin.placeholder', [
            'title' => 'Pengaturan',
            'description' => 'Atur identitas bisnis, masa simpan file, dan opsi booth.',
        ])->name('settings.index');
    });
});
