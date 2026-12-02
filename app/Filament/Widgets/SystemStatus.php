<?php

namespace App\Filament\Widgets;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Throwable;

class SystemStatus extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'System';

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $beat = Cache::get('scheduler:heartbeat');
        $kill = (bool) Setting::get('kill_switch', false);
        try {
            $queued = DB::table('jobs')->count();
            $failed = DB::table('failed_jobs')->count();
        } catch (Throwable) {
            $queued = $failed = null;
        }

        return [
            Stat::make('Automation', $kill ? 'Stopped (kill switch)' : str(Setting::get('operating_mode', 'semi_automatic'))->replace('_', '-')->ucfirst())
                ->color($kill ? 'danger' : 'success'),
            Stat::make('Scheduler', $beat ? 'Running' : 'No heartbeat')
                ->description($beat ? 'last run '.\Illuminate\Support\Carbon::parse($beat)->diffForHumans() : 'add the cron job (see DEPLOYMENT.md)')
                ->color($beat && now()->diffInMinutes($beat, true) < 5 ? 'success' : 'danger'),
            Stat::make('Queue', $queued === null ? '—' : $queued.' waiting')
                ->description($failed === null ? '' : $failed.' failed jobs')
                ->color($failed ? 'warning' : 'gray'),
        ];
    }
}
