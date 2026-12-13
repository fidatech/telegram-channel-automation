<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\PublicationStatus;
use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Publication;
use App\Models\Setting;
use App\Services\Scheduling\ContentScheduler;
use App\Services\Scheduling\UpcomingSelector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulerTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('content:import', ['path' => base_path('content-library/validated/batch-0001.jsonl')]);
    }

    public function test_it_fills_every_slot_once_and_is_idempotent(): void
    {
        $this->artisan('content:schedule', ['--days' => 3])->assertSuccessful();
        $count = Publication::count();
        $this->assertGreaterThanOrEqual(2 * 6 * 3, $count); // 2 channels × 6 slots × 3 full days (+ today's remaining)
        $this->artisan('content:schedule', ['--days' => 3])->assertSuccessful();
        $this->assertSame($count, Publication::count());
    }

    public function test_no_topic_repeats_on_a_channel_and_siblings_share_topics(): void
    {
        $this->artisan('content:schedule', ['--days' => 5]);
        foreach (Channel::all() as $channel) {
            $ids = Publication::where('channel_id', $channel->id)->pluck('content_item_id');
            $this->assertSame($ids->count(), $ids->unique()->count(), "duplicates on {$channel->name}");
        }
        [$ps, $da] = Channel::orderBy('id')->get();
        $psTopics = Publication::where('channel_id', $ps->id)->orderBy('scheduled_at')->pluck('content_item_id')->all();
        $daTopics = Publication::where('channel_id', $da->id)->orderBy('scheduled_at')->pluck('content_item_id')->all();
        $this->assertSame($psTopics, $daTopics, 'Pashto and Dari should carry the same topic in the same slot');
    }

    public function test_consecutive_slots_avoid_the_same_category(): void
    {
        $this->artisan('content:schedule', ['--days' => 5]);
        $channel = Channel::first();
        $cats = Publication::where('channel_id', $channel->id)->orderBy('scheduled_at')->with('contentItem')->get()->pluck('contentItem.category_id')->all();
        $repeats = 0;
        for ($i = 1; $i < count($cats); $i++) {
            $repeats += $cats[$i] === $cats[$i - 1] ? 1 : 0;
        }
        $this->assertLessThanOrEqual(1, $repeats);
    }

    public function test_only_approved_content_when_unreviewed_scheduling_is_off(): void
    {
        Setting::put('schedule_unreviewed', false);
        $this->artisan('content:schedule', ['--days' => 2]);
        $this->assertSame(0, Publication::count());

        $items = ContentItem::orderBy('code')->limit(3)->get();
        foreach ($items as $item) {
            $item->update(['status' => ContentStatus::Approved]);
            $item->translations()->update(['status' => ContentStatus::Approved->value]);
        }
        $this->artisan('content:schedule', ['--days' => 2]);
        $this->assertSame(6, Publication::count()); // 3 approved topics × 2 channels
        $this->assertEqualsCanonicalizing($items->pluck('id')->all(), Publication::pluck('content_item_id')->unique()->values()->all());
    }

    public function test_moving_a_post_keeps_its_slot_and_cancelling_frees_it(): void
    {
        $this->artisan('content:schedule', ['--days' => 1]);
        $before = Publication::count();
        $p = Publication::orderBy('scheduled_at')->first();
        $p->update(['scheduled_at' => $p->scheduled_at->addMinutes(45)]);
        $this->artisan('content:schedule', ['--days' => 1]);
        $this->assertSame($before, Publication::count(), 'a moved post still occupies its slot');

        $p->update(['status' => PublicationStatus::Cancelled, 'slot_key' => null]);
        $this->artisan('content:schedule', ['--days' => 1]);
        $this->assertSame($before + 1, Publication::count(), 'the freed slot gets a new post');
        $this->assertNotSame($p->content_item_id, Publication::where('channel_id', $p->channel_id)->latest('id')->value('content_item_id'));
    }

    public function test_upcoming_selector_counts_topics_once(): void
    {
        $this->artisan('content:schedule', ['--days' => 3]);
        $items = app(UpcomingSelector::class)->select('next_10');
        $this->assertCount(10, $items);
        $this->assertSame(10, $items->pluck('id')->unique()->count());
        $first = Publication::orderBy('scheduled_at')->value('content_item_id');
        $this->assertSame($first, $items->first()->id);
    }

    private function approveItem(ContentItem $item): void
    {
        $item->update(['status' => ContentStatus::Approved]);
        $item->translations()->update(['status' => ContentStatus::Approved->value]);
    }

    /** Content item ids on one channel, in calendar order. */
    private function calendar(Channel $channel): array
    {
        return Publication::where('channel_id', $channel->id)->orderBy('scheduled_at')->orderBy('id')->pluck('content_item_id')->all();
    }

    public function test_an_approved_topic_off_the_calendar_takes_the_earliest_slot(): void
    {
        $this->artisan('content:schedule', ['--days' => 2]);
        $scheduled = Publication::pluck('content_item_id')->unique();
        $item = ContentItem::whereNotIn('id', $scheduled)->orderBy('code')->firstOrFail();
        $this->approveItem($item);
        $count = Publication::count();
        [$ps, $da] = Channel::orderBy('id')->get();
        $replaced = $this->calendar($ps)[0];

        $this->artisan('content:schedule', ['--days' => 2])->assertSuccessful();

        $this->assertSame($count, Publication::count(), 'no slot is added or lost');
        $this->assertSame($item->id, $this->calendar($ps)[0]);
        $this->assertSame($item->id, $this->calendar($da)[0]);
        $this->assertSame($this->calendar($ps), $this->calendar($da), 'Pashto and Dari still share topics');
        $this->assertNotContains($replaced, $this->calendar($ps), 'the waiting topic returns to the library');
        $first = Publication::where('channel_id', $ps->id)->orderBy('scheduled_at')->first();
        $this->assertSame(ContentStatus::Approved, $first->translation->status);
    }

    public function test_an_approved_post_later_on_the_calendar_swaps_into_the_earliest_slot(): void
    {
        $this->artisan('content:schedule', ['--days' => 3]);
        [$ps] = Channel::orderBy('id')->get();
        $before = $this->calendar($ps);
        $late = $before[7];
        $this->approveItem(ContentItem::find($late));

        $this->artisan('content:schedule', ['--days' => 3]);

        $after = $this->calendar($ps);
        $this->assertSame($late, $after[0]);
        $this->assertSame($before[0], $after[7], 'the two posts swap topics');
        $this->assertEqualsCanonicalizing($before, $after);
    }

    public function test_moved_posts_and_the_setting_are_respected(): void
    {
        $this->artisan('content:schedule', ['--days' => 2]);
        [$ps] = Channel::orderBy('id')->get();
        $first = Publication::where('channel_id', $ps->id)->orderBy('scheduled_at')->first();
        $first->update(['scheduled_at' => $first->scheduled_at->addMinutes(20)]); // an editor moved it
        $item = ContentItem::whereNotIn('id', Publication::pluck('content_item_id'))->orderBy('code')->firstOrFail();
        $this->approveItem($item);

        Setting::put('promote_approved', false);
        $this->assertSame([], app(ContentScheduler::class)->promoteApproved());
        $this->assertFalse(Publication::where('content_item_id', $item->id)->exists());

        Setting::put('promote_approved', true);
        app(ContentScheduler::class)->promoteApproved();
        $this->assertSame($first->content_item_id, $first->fresh()->content_item_id, 'a moved post keeps its topic');
        $this->assertTrue(Publication::where('channel_id', $ps->id)->where('content_item_id', $item->id)->exists());
    }
}
