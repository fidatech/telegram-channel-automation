<?php

namespace App\Services\Scheduling;

use App\Enums\ContentStatus;
use App\Enums\PublicationStatus;
use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Publication;
use App\Models\PublishingSlot;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Fills every channel's daily slots for the next N days with content from the library.
 *
 * - Each slot occurrence is filled once (slot_key = "<slot id>@<local date>"), even if a post is moved later.
 * - A topic is never scheduled twice on the same channel (cancelled posts excepted).
 * - Sibling channels of the same brand (Pashto / Dari) get the same topic in the same slot when possible,
 *   so one shared base image serves both.
 * - Candidates are scored for slot format, recommended time of day, priority, and recent category/format repeats.
 */
class ContentScheduler
{
    private const TIME_OF_DAY = [
        'morning' => [5, 11], 'midday' => [11, 14], 'afternoon' => [14, 18], 'evening' => [18, 21], 'night' => [21, 29],
    ];

    private const RECENT_WINDOW = 6;

    /** @return array{created:int, skipped:int, empty:int, per_channel: array<string,int>} */
    public function schedule(?int $days = null, ?Channel $only = null, bool $dryRun = false): array
    {
        $days ??= (int) Setting::get('publishing_horizon_days', 30);
        $lock = Cache::lock('content-scheduler', 300);
        if (! $lock->get()) {
            throw new \RuntimeException('Another scheduling run is in progress.');
        }
        try {
            $stats = ['created' => 0, 'skipped' => 0, 'empty' => 0, 'per_channel' => []];
            $channels = Channel::query()->with(['slots' => fn ($q) => $q->where('is_active', true), 'language'])
                ->when($only, fn ($q) => $q->whereKey($only->id))
                ->orderBy('id')->get()->filter(fn (Channel $c) => $c->slots->isNotEmpty());

            foreach ($this->occurrences($channels, $days) as [$channel, $slot, $localDate, $utc]) {
                $key = $slot->id.'@'.$localDate;
                if (Publication::where('channel_id', $channel->id)->where('slot_key', $key)->exists()) {
                    $stats['skipped']++;

                    continue;
                }
                $item = $this->pick($channel, $slot, $localDate, $utc);
                if (! $item) {
                    $stats['empty']++;

                    continue;
                }
                $translation = $item->translations->firstWhere('language_id', $channel->language_id);
                if (! $dryRun) {
                    DB::transaction(fn () => Publication::create([
                        'channel_id' => $channel->id,
                        'content_item_id' => $item->id,
                        'content_translation_id' => $translation->id,
                        'publishing_slot_id' => $slot->id,
                        'slot_key' => $key,
                        'scheduled_at' => $utc,
                        'status' => PublicationStatus::Scheduled,
                    ]));
                }
                $stats['created']++;
                $stats['per_channel'][$channel->name] = ($stats['per_channel'][$channel->name] ?? 0) + 1;
            }

            return $stats;
        } finally {
            $lock->release();
        }
    }

    /**
     * Slot occurrences in time order across all channels, so sibling channels are filled slot by slot together.
     *
     * @return list<array{0: Channel, 1: PublishingSlot, 2: string, 3: CarbonImmutable}>
     */
    public function occurrences(Collection $channels, int $days): array
    {
        $out = [];
        $earliest = CarbonImmutable::now('UTC')->addMinutes(10);
        foreach ($channels as $channel) {
            $tz = $channel->timezone ?: 'Asia/Kabul';
            $today = CarbonImmutable::now($tz)->startOfDay();
            for ($d = 0; $d <= $days; $d++) {
                $date = $today->addDays($d);
                foreach ($channel->slots as $slot) {
                    if ($slot->weekdays && ! in_array((string) $date->dayOfWeek, array_map('strval', $slot->weekdays), true)) {
                        continue;
                    }
                    $local = CarbonImmutable::parse($date->toDateString().' '.substr($slot->local_time, 0, 5), $tz);
                    $utc = $local->utc();
                    if ($utc->lt($earliest)) {
                        continue;
                    }
                    $out[] = [$channel, $slot, $date->toDateString(), $utc];
                }
            }
        }
        usort($out, fn ($a, $b) => [$a[3]->timestamp, $a[1]->sort, $a[0]->id] <=> [$b[3]->timestamp, $b[1]->sort, $b[0]->id]);

        return $out;
    }

    public function pick(Channel $channel, PublishingSlot $slot, string $localDate, CarbonImmutable $utc): ?ContentItem
    {
        $allowed = [ContentStatus::Approved->value];
        if (Setting::get('schedule_unreviewed', true)) {
            $allowed[] = ContentStatus::PendingReview->value;
        }

        // Topics an editor cancelled on this channel are not brought back automatically.
        $cancelled = Publication::where('channel_id', $channel->id)->where('status', PublicationStatus::Cancelled->value)
            ->pluck('content_item_id')->flip();

        // 1. Same topic as a sibling channel's post in the same slot position that day.
        $sibling = Publication::query()
            ->join('channels', 'channels.id', '=', 'publications.channel_id')
            ->join('publishing_slots', 'publishing_slots.id', '=', 'publications.publishing_slot_id')
            ->where('channels.brand_id', $channel->brand_id)
            ->where('channels.id', '!=', $channel->id)
            ->where('publications.slot_key', 'like', '%@'.$localDate)
            ->where('publishing_slots.sort', $slot->sort)
            ->where('publications.status', '!=', PublicationStatus::Cancelled->value)
            ->pluck('publications.content_item_id');
        foreach ($sibling as $itemId) {
            if (isset($cancelled[$itemId])) {
                continue;
            }
            $item = $this->eligibleQuery($channel, $allowed)->whereKey($itemId)->first();
            if ($item) {
                return $item;
            }
        }

        // 2. Best fresh candidate.
        $recent = Publication::where('channel_id', $channel->id)
            ->where('status', '!=', PublicationStatus::Cancelled->value)
            ->where('scheduled_at', '<', $utc)
            ->orderByDesc('scheduled_at')->limit(self::RECENT_WINDOW)
            ->with('contentItem:id,category_id,format')->get()->pluck('contentItem')->filter();
        $recentCats = $recent->pluck('category_id')->all();
        $lastFormat = $recent->first()?->format;
        $hour = (int) $utc->setTimezone($channel->timezone ?: 'Asia/Kabul')->format('G');

        $candidates = $this->eligibleQuery($channel, $allowed)
            ->orderByDesc('priority')->orderBy('publish_count')->orderBy('code')
            ->limit(400)->get(['id', 'code', 'category_id', 'format', 'priority', 'time_slot', 'status']);

        $best = null;
        $bestScore = -INF;
        foreach ($candidates as $c) {
            $score = $c->priority * 2 - (isset($cancelled[$c->id]) ? 1000 : 0);
            if ($slot->formats && in_array($c->format, $slot->formats, true)) {
                $score += 30;
            }
            if ($c->time_slot && isset(self::TIME_OF_DAY[$c->time_slot])) {
                [$from, $to] = self::TIME_OF_DAY[$c->time_slot];
                $h = $hour < 5 ? $hour + 24 : $hour;
                $score += ($h >= $from && $h < $to) ? 8 : 0;
            }
            $pos = array_search($c->category_id, $recentCats, true);
            if ($pos !== false) {
                $score -= 40 - $pos * 5; // the more recent the repeat, the bigger the penalty
            }
            if ($lastFormat && $c->format === $lastFormat) {
                $score -= 10;
            }
            if ($c->status === ContentStatus::Approved) {
                $score += 15; // reviewed content first
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $c;
            }
        }

        return $best ? $this->eligibleQuery($channel, $allowed)->whereKey($best->id)->first() : null;
    }

    private function eligibleQuery(Channel $channel, array $allowed)
    {
        return ContentItem::query()
            ->where('brand_id', $channel->brand_id)
            ->whereIn('status', $allowed)
            ->whereHas('translations', fn ($t) => $t->where('language_id', $channel->language_id)->whereIn('status', $allowed))
            ->whereDoesntHave('publications', fn ($p) => $p->where('channel_id', $channel->id)
                ->whereNotIn('status', [PublicationStatus::Cancelled->value, PublicationStatus::Missed->value]))
            ->with(['translations' => fn ($t) => $t->where('language_id', $channel->language_id)]);
    }
}
