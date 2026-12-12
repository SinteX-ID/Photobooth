<?php

use App\Http\Controllers\DownloadController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'booth.index')->name('booth.welcome');

Route::get('/d/{code}', [DownloadController::class, 'show'])->name('download.show');
Route::get('/d/{code}/photo/preview', [DownloadController::class, 'photoPreview'])->name('download.photo.preview');
Route::get('/d/{code}/photo', [DownloadController::class, 'photo'])->name('download.photo');
Route::get('/d/{code}/video', [DownloadController::class, 'video'])->name('download.video');
