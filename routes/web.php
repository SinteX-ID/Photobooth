<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\DownloadController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'booth.index')->name('booth.welcome');

Route::get('/d/{code}', [DownloadController::class, 'show'])->name('download.show');
Route::get('/d/{code}/photo/preview', [DownloadController::class, 'photoPreview'])->name('download.photo.preview');
Route::get('/d/{code}/photo', [DownloadController::class, 'photo'])->name('download.photo');
Route::get('/d/{code}/video', [DownloadController::class, 'video'])->name('download.video');

// Guest-reachable admin login. Everything else under /admin lives in
// routes/admin.php behind the "admin" middleware.
Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:admin-login')
        ->name('login.store');
});
