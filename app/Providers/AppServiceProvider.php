<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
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
        // Super administrators can do everything; everyone else needs the permission.
        Gate::before(fn (User $user) => $user->hasRole('super_admin') ? true : null);

        // Show times in the brand time zone in the admin panel (stored in UTC).
        try {
            \Filament\Support\Facades\FilamentTimezone::set((string) \App\Models\Setting::get('timezone', 'Asia/Kabul'));
        } catch (\Throwable) {
        }

        RateLimiter::for('api', fn ($request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
    }
}
