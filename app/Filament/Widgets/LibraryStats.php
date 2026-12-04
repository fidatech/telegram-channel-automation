<?php

namespace App\Filament\Widgets;

use App\Enums\ContentStatus;
use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\ContentTranslation;
use App\Models\ImagePrompt;
use App\Models\MediaAsset;
use App\Models\Setting;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Real counts from the database and content-library/progress.json — nothing hardcoded. */
class LibraryStats extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $target = (int) Setting::get('canonical_target', 10000);
        $items = ContentItem::count();
        $byLang = ContentTranslation::query()->join('languages', 'languages.id', '=', 'content_translations.language_id')
            ->selectRaw('languages.suffix, count(*) as n, sum(case when content_translations.status = ? then 1 else 0 end) as approved', [ContentStatus::Approved->value])
            ->groupBy('languages.suffix')->get()->keyBy('suffix');
        $pending = ContentTranslation::where('status', ContentStatus::PendingReview)->count();
        $prompts = ImagePrompt::count();
        $images = MediaAsset::where('variant', 'BASE')->where('status', 'approved')->distinct('content_item_id')->count('content_item_id');
        $progress = $this->fileProgress();
        $perDay = max(1, (int) Setting::get('posts_per_channel_daily', 6));
        $approvedBoth = ContentItem::where('status', ContentStatus::Approved)->count();

        return [
            Stat::make('Canonical topics in database', number_format($items))
                ->description(number_format($items / max($target, 1) * 100, 1).'% of '.number_format($target).' target')
                ->color('primary'),
            Stat::make('Pashto posts', number_format($byLang['PS']->n ?? 0))
                ->description(number_format($byLang['PS']->approved ?? 0).' approved'),
            Stat::make('Dari posts', number_format($byLang['DA']->n ?? 0))
                ->description(number_format($byLang['DA']->approved ?? 0).' approved'),
            Stat::make('Waiting for review', number_format($pending))
                ->description('localized posts')
                ->color($pending ? 'warning' : 'success'),
            Stat::make('Written by Claude (files)', $progress ? number_format($progress['validated_topics']) : '—')
                ->description($progress ? 'last batch '.($progress['last_successful_batch'] ?? '—').', next '.$progress['next_batch_number'] : 'progress.json not found'),
            Stat::make('Image prompts', number_format($prompts))
                ->description(number_format($images).' topics have an approved image'),
            Stat::make('Approved inventory', number_format($approvedBoth))
                ->description('≈ '.number_format(intdiv($approvedBoth, $perDay)).' days at '.$perDay.'/day'),
            Stat::make('Active channels', Channel::where('is_active', true)->where('is_paused', false)->whereNotNull('verified_at')->count().' / '.Channel::count())
                ->description(\App\Models\Publication::where('status', 'published')->where('published_at', '>=', now()->subDay())->count().' posts published in the last 24 h'),
        ];
    }

    private function fileProgress(): ?array
    {
        $file = config('automation.content_library_path').'/progress.json';

        return is_file($file) ? json_decode(file_get_contents($file), true) : null;
    }
}
