<?php

namespace App\Services\Scheduling;

use App\Enums\ContentStatus;
use App\Enums\PublicationStatus;
use App\Models\AuditLog;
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
 * - promoteApproved() moves approved posts into the earliest upcoming slots (see there).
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
     * Approved posts go first: the earliest upcoming slots holding text that is still waiting for review take
     * approved text instead — either an approved topic that is not on this channel's calendar yet, or one
     * scheduled later (the two posts swap topics, so the later slot is never left empty). Posts due within
     * 10 minutes, published or held posts, and posts an editor moved off their slot time are left alone.
     *
     * Every channel uses the same order (approved posts by time, then free approved topics by priority and code),
     * so Pashto and Dari keep sharing a topic in the same slot when both translations are approved.
     *
     * @return array<string,int> promoted posts per channel name
     */
    public function promoteApproved(?Channel $only = null, bool $dryRun = false): array
    {
        if (! Setting::get('promote_approved', true)) {
            return [];
        }
        $lock = Cache::lock('content-scheduler', 300);
        if (! $lock->get()) {
            return []; // a scheduling run is busy; the next hourly run promotes
        }
        try {
            $out = [];
            $channels = Channel::query()->when($only, fn ($q) => $q->whereKey($only->id))->orderBy('id')->get();
            foreach ($channels as $channel) {
                $n = $this->promoteOnChannel($channel, $dryRun);
                if ($n) {
                    $out[$channel->name] = $n;
                }
            }

            return $out;
        } finally {
            $lock->release();
        }
    }

    private function promoteOnChannel(Channel $channel, bool $dryRun): int
    {
        $earliest = now()->addMinutes(10);
        $approved = ContentStatus::Approved->value;
        $upcoming = Publication::query()
            ->where('channel_id', $channel->id)->where('status', PublicationStatus::Scheduled->value)
            ->whereNotNull('slot_key')->where('scheduled_at', '>=', $earliest)
            ->with(['translation:id,status', 'slot:id,local_time', 'channel:id,timezone'])
            ->orderBy('scheduled_at')->orderBy('id')->get()
            ->filter(fn (Publication $p) => $this->onSlotTime($p))->values();

        $isApproved = fn (Publication $p) => $p->translation?->status === ContentStatus::Approved;

        // Approved topics not on this channel's calendar (missed or never scheduled), best first.
        $cancelled = Publication::where('channel_id', $channel->id)->where('status', PublicationStatus::Cancelled->value)->pluck('content_item_id');
        $free = ContentItem::query()
            ->where('brand_id', $channel->brand_id)
            ->whereIn('status', [ContentStatus::Approved->value, ContentStatus::PendingReview->value])
            ->whereNotIn('id', $cancelled)
            ->whereHas('translations', fn ($t) => $t->where('language_id', $channel->language_id)->where('status', $approved))
            ->whereDoesntHave('publications', fn ($p) => $p->where('channel_id', $channel->id)
                ->whereNotIn('status', [PublicationStatus::Cancelled->value, PublicationStatus::Missed->value]))
            ->with(['translations' => fn ($t) => $t->where('language_id', $channel->language_id)])
            ->orderByDesc('priority')->orderBy('code')->get();

        $promoted = 0;
        $n = $upcoming->count();
        for ($i = 0; $i < $n; $i++) {
            $target = $upcoming[$i];
            if ($isApproved($target)) {
                continue;
            }
            // 1. An approved post later on the calendar moves up (topics swap).
            $later = null;
            for ($j = $i + 1; $j < $n; $j++) {
                if ($isApproved($upcoming[$j])) {
                    $later = $upcoming[$j];
                    break;
                }
            }
            if ($later) {
                if (! $dryRun) {
                    DB::transaction(function () use ($target, $later) {
                        $a = [$target->content_item_id, $target->content_translation_id];
                        $target->update(['content_item_id' => $later->content_item_id, 'content_translation_id' => $later->content_translation_id, 'rendered_text' => null]);
                        $later->update(['content_item_id' => $a[0], 'content_translation_id' => $a[1], 'rendered_text' => null]);
                    });
                }
                [$target->translation, $later->translation] = [$later->translation, $target->translation];
                $promoted++;

                continue;
            }
            // 2. A free approved topic takes the slot; the waiting topic returns to the library.
            $item = $free->shift();
            if (! $item) {
                break;
            }
            $translation = $item->translations->first();
            if (! $dryRun) {
                $target->update(['content_item_id' => $item->id, 'content_translation_id' => $translation->id, 'rendered_text' => null]);
            }
            $target->setRelation('translation', $translation);
            $promoted++;
        }
        if ($promoted && ! $dryRun) {
            AuditLog::record('publications.promoted_approved', $channel, ['count' => $promoted]);
        }

        return $promoted;
    }

    /** False when an editor moved the post away from its slot's time (then it keeps its topic). */
    private function onSlotTime(Publication $p): bool
    {
        if (! $p->slot) {
            return false;
        }
        $tz = $p->channel?->timezone ?: 'Asia/Kabul';

        return $p->scheduled_at->copy()->setTimezone($tz)->format('H:i') === substr($p->slot->local_time, 0, 5);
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
