<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('api-public', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip() ?: 'guest');
        });

        RateLimiter::for('uploads', function (Request $request) {
            return Limit::perHour(60)->by($request->ip() ?: 'guest');
        });

        // Only invalid download-code lookups are counted (see DownloadController),
        // so a valid page can be refreshed without eating the visitor's quota.
        RateLimiter::for('download-codes', function (Request $request) {
            return Limit::perHour(30)->by($request->ip() ?: 'guest');
        });

        // Admin login: five attempts per minute per email + IP (throttle:admin-login).
        RateLimiter::for('admin-login', function (Request $request) {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(5)->by(($request->ip() ?: 'guest').'|'.$email);
        });

        // Voucher keypad: guessing codes is pointless at this rate. The hourly
        // cap also stops a queue of mistyped codes from locking the kiosk out.
        RateLimiter::for('voucher-redeem', function (Request $request) {
            $ip = $request->ip() ?: 'guest';

            return [
                Limit::perMinute(10)->by($ip),
                Limit::perHour(60)->by($ip),
            ];
        });

        // Operator PIN: five tries per minute per IP, thirty per hour.
        RateLimiter::for('operator-verify', function (Request $request) {
            $ip = $request->ip() ?: 'guest';

            return [
                Limit::perMinute(5)->by($ip),
                Limit::perHour(30)->by($ip),
            ];
        });
    }
}
