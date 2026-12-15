<?php

use App\Http\Controllers\Api\V1\BoothSessionController;
use App\Http\Controllers\Api\V1\FrameController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\OperatorVerifyController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\VoucherRedeemController;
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

    // Kiosk access: reserve a voucher code, or unlock operator mode with a PIN.
    Route::post('/vouchers/redeem', [VoucherRedeemController::class, 'store'])
        ->middleware('throttle:voucher-redeem')
        ->name('vouchers.redeem');

    Route::post('/operator/verify', [OperatorVerifyController::class, 'store'])
        ->middleware('throttle:operator-verify')
        ->name('operator.verify');

    Route::post('/booth-sessions/{code}/print', [BoothSessionController::class, 'recordPrint'])
        ->middleware('throttle:api-public')
        ->name('booth-sessions.print');

    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('auth:sanctum')->name('user');
});
