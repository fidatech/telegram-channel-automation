<?php

namespace App\Filament\Resources\Publications\Widgets;

use App\Enums\ContentStatus;
use App\Enums\PublicationStatus;
use App\Models\Publication;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ScheduledPostsStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = '60s';

    protected function getColumns(): int
    {
        return 6;
    }

    protected function getStats(): array
    {
        $upcoming = Publication::query()->whereIn('status', [PublicationStatus::Scheduled->value, PublicationStatus::Held->value])
            ->where('scheduled_at', '>=', now());
        $total = (clone $upcoming)->count();
        $textOk = fn ($q) => $q->whereHas('translation', fn ($t) => $t->where('status', ContentStatus::Approved->value));
        $imageOk = fn ($q) => $q->whereHas('contentItem', fn ($c) => $c->whereHas('media', fn ($m) => $m->where('variant', 'BASE')->where('status', 'approved')));
        $ready = (clone $upcoming)->where($textOk)->where($imageOk)->count();
        $week = (clone $upcoming)->where('scheduled_at', '<=', now()->addDays(7));
        $missingWeek = (clone $week)->whereHas('contentItem', fn ($c) => $c->whereDoesntHave('media', fn ($m) => $m->where('variant', 'BASE')))->count();
        $pendingImages = (clone $upcoming)->whereHas('contentItem', fn ($c) => $c->whereHas('media', fn ($m) => $m->where('variant', 'BASE')->where('status', 'pending_approval')))->count();
        $next24 = (clone $upcoming)->where('scheduled_at', '<=', now()->addDay())->count();
        $held = Publication::where('status', PublicationStatus::Held)->count();

        return [
            Stat::make('Scheduled', number_format($total))->description('upcoming publications'),
            Stat::make('Ready to publish', number_format($ready))->description('text and image approved')->color($ready ? 'success' : 'gray'),
            Stat::make('Missing images', number_format($missingWeek))->description('in the next 7 days')->color($missingWeek ? 'danger' : 'success'),
            Stat::make('Images to approve', number_format($pendingImages)),
            Stat::make('Next 24 hours', number_format($next24)),
            Stat::make('Held', number_format($held))->description('waiting for a fix')->color($held ? 'warning' : 'gray'),
        ];
    }
}
