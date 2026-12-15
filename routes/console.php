<?php

use App\Models\Setting;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
|
| The production host has no daemons and no process functions (proc_open,
| escapeshellarg are disabled), so Schedule::command() would break. Every task
| is a closure that calls Artisan in-process; cPanel runs `schedule:run` every
| minute.
|
*/

// Written every minute so booth:cron-check can prove cron is alive.
Schedule::call(fn () => Setting::put('scheduler_last_run_at', now()->toIso8601String()))
    ->everyMinute()
    ->description('Scheduler heartbeat');

Schedule::call(fn () => Artisan::call('booth:prune-expired'))
    ->dailyAt('03:00')
    ->description('Delete expired booth sessions and their files');
