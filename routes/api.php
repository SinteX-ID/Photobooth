<?php

use App\Http\Controllers\Api\V1\BoothSessionController;
use App\Http\Controllers\Api\V1\FrameController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\SettingController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware('throttle:api-public')->group(function (): void {
        Route::get('/health', [HealthController::class, 'show'])->name('health');
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::get('/frames', [FrameController::class, 'index'])->name('frames.index');
    });

    Route::post('/booth-sessions', [BoothSessionController::class, 'store'])
        ->middleware('throttle:uploads')
        ->name('booth-sessions.store');

    Route::post('/booth-sessions/{code}/print', [BoothSessionController::class, 'recordPrint'])
        ->middleware('throttle:api-public')
        ->name('booth-sessions.print');

    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('auth:sanctum')->name('user');
});
