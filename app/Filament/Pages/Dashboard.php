<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\CategoryCoverage;
use App\Filament\Widgets\LibraryStats;
use App\Filament\Widgets\SystemStatus;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    public function getWidgets(): array
    {
        return [LibraryStats::class, SystemStatus::class, CategoryCoverage::class];
    }

    public function getColumns(): int|array
    {
        return 2;
    }
}
