<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Heartbeat: lets the dashboard show whether the cron job is running.
Schedule::call(fn () => Cache::forever('scheduler:heartbeat', now()->toIso8601String()))->everyMinute()->name('heartbeat');

// Keep every channel's calendar filled for the publishing horizon (idempotent; only empty slots are filled).
Schedule::command('content:schedule')->hourlyAt(7)->withoutOverlapping(30)->name('content-schedule');

// Daily image run for upcoming publications (time and time zone from Settings; off until enabled).
Schedule::command('images:generate-upcoming')
    ->dailyAt(substr((string) App\Models\Setting::get('daily_image_time', '03:00'), 0, 5))
    ->timezone((string) App\Models\Setting::get('timezone', 'Asia/Kabul'))
    ->withoutOverlapping(60)->name('images-daily');

// Quotas reset: re-queue image tasks that waited for quota or budget.
Schedule::command('images:resume')->hourlyAt(20)->name('images-resume');

// Publishing: due posts every minute (missed ones are not sent late), admin alert linking every 5 minutes.
Schedule::command('content:publish-due')->everyMinute()->withoutOverlapping(5)->name('publish-due');
Schedule::command('telegram:link-admins')->everyFiveMinutes()->withoutOverlapping(5)->name('telegram-link-admins');

// Bounded queue worker for shared hosting (cPanel). On a VPS use Supervisor instead (see DEPLOYMENT.md)
// and set QUEUE_WORKER_VIA_SCHEDULER=false.
if (config('automation.queue_worker_via_scheduler')) {
    // Two bounded workers so a slow image request can never delay a scheduled post.
    Schedule::command('queue:work --queue=publishing --stop-when-empty --max-time=55 --tries=10')
        ->everyMinute()->withoutOverlapping(5)->runInBackground()->name('queue-worker-publishing');
    Schedule::command('queue:work --queue=default,images --stop-when-empty --max-time=55 --tries=3')
        ->everyMinute()->withoutOverlapping(5)->runInBackground()->name('queue-worker-images');
}
