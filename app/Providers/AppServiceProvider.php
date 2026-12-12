<?php

namespace App\Providers;

use App\Support\CommandRunner;
use App\Support\SymfonyCommandRunner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CommandRunner::class, SymfonyCommandRunner::class);
    }

    public function boot(): void
    {
        RateLimiter::for('api-public', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip() ?: 'guest');
        });

        RateLimiter::for('uploads', function (Request $request) {
            return Limit::perHour(60)->by($request->ip() ?: 'guest');
        });

        RateLimiter::for('auth', function (Request $request) {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(5)->by(($request->ip() ?: 'guest').'|'.$email);
        });
    }
}
