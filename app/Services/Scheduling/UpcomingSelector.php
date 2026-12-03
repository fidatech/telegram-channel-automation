<?php

namespace App\Services\Scheduling;

use App\Enums\PublicationStatus;
use App\Models\ContentItem;
use App\Models\Publication;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Picks the canonical topics behind upcoming publications, in publishing order, for image work
 * (export now; generation in Phase 4). Pashto and Dari posts of one topic count once.
 */
class UpcomingSelector
{
    public const PRESETS = [
        'next_10' => 'Next 10 topics',
        'next_25' => 'Next 25 topics',
        'next_50' => 'Next 50 topics',
        'next_100' => 'Next 100 topics',
        'tomorrow' => 'Tomorrow’s publications',
        'next_7_days' => 'The next 7 days',
        'range' => 'A date range',
    ];

    /** @return Collection<int, ContentItem> */
    public function select(string $preset, bool $onlyMissingImages = false, ?string $from = null, ?string $until = null, int $max = 100, string $tz = 'Asia/Kabul'): Collection
    {
        $now = CarbonImmutable::now($tz);
        [$start, $end, $limit] = match ($preset) {
            'next_10' => [$now, null, 10],
            'next_25' => [$now, null, 25],
            'next_50' => [$now, null, 50],
            'next_100' => [$now, null, 100],
            'tomorrow' => [$now->addDay()->startOfDay(), $now->addDay()->endOfDay(), $max],
            'next_7_days' => [$now, $now->addDays(7)->endOfDay(), $max],
            'range' => [CarbonImmutable::parse($from ?? 'today', $tz)->startOfDay(), CarbonImmutable::parse($until ?? $from ?? 'today', $tz)->endOfDay(), $max],
            default => throw new \InvalidArgumentException("Unknown preset $preset"),
        };
        $limit = min($limit, $max);

        $ids = Publication::query()
            ->whereIn('status', [PublicationStatus::Scheduled->value, PublicationStatus::Held->value])
            ->where('scheduled_at', '>=', $start->utc())
            ->when($end, fn ($q) => $q->where('scheduled_at', '<=', $end->utc()))
            ->when($onlyMissingImages, fn ($q) => $q->whereHas('contentItem', fn ($c) => $c->whereDoesntHave('media', fn ($m) => $m->where('variant', 'BASE'))))
            ->orderBy('scheduled_at')
            ->pluck('content_item_id')->unique()->take($limit)->values();

        $items = ContentItem::with(['imagePrompt', 'translations.language', 'brand'])->whereKey($ids)->get()->keyBy('id');

        return $ids->map(fn ($id) => $items[$id] ?? null)->filter()->values();
    }
}
