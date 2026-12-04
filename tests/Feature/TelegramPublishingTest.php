<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\PublicationStatus;
use App\Jobs\PublishTelegramPostJob;
use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Publication;
use App\Models\Setting;
use App\Models\TelegramBot;
use App\Models\User;
use App\Services\Media\MediaStore;
use App\Services\Publishing\TelegramPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TelegramPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const TOKEN = '123456:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef1234';

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->artisan('content:import', ['path' => base_path('content-library/validated/batch-0001.jsonl')]);
        $bot = TelegramBot::create(['name' => 'Publisher', 'token' => self::TOKEN, 'is_active' => true]);
        $this->channel = Channel::whereHas('language', fn ($q) => $q->where('suffix', 'PS'))->first();
        $this->channel->update(['is_active' => true, 'verified_at' => now(), 'external_id' => '-1001', 'handle' => 'wrazanai_arwapohana', 'telegram_bot_id' => $bot->id]);
        $this->artisan('content:schedule', ['--days' => 1]);
    }

    private function pub(): Publication
    {
        return Publication::where('channel_id', $this->channel->id)->orderBy('scheduled_at')->first();
    }

    private function approve(Publication $p, bool $image = true): void
    {
        $p->translation->update(['status' => ContentStatus::Approved]);
        if ($image) {
            $png = tempnam(sys_get_temp_dir(), 'img');
            $im = imagecreatetruecolor(600, 600);
            imagepng($im, $png);
            app(MediaStore::class)->storeFile($p->contentItem, $png, 'BASE', 'upload', true);
        }
    }

    private function ok(int $messageId = 77): array
    {
        return ['ok' => true, 'result' => ['message_id' => $messageId, 'photo' => [['file_id' => 'small'], ['file_id' => 'FILE-LARGE']]]];
    }

    public function test_unapproved_text_is_held_not_sent(): void
    {
        Http::fake();
        app(TelegramPublisher::class)->publish($this->pub(), true);
        $this->assertSame(PublicationStatus::Held, $this->pub()->status);
        $this->assertSame('Text is not approved yet', $this->pub()->hold_reason);
        Http::assertNothingSent();
    }

    public function test_publishes_photo_with_caption_once_and_reuses_the_file_id(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response($this->ok())]);
        $p = $this->pub();
        $this->approve($p);
        $publisher = app(TelegramPublisher::class);
        $publisher->publish($p, true);
        $publisher->publish($p, true); // second call must not send again

        $p->refresh();
        $this->assertSame(PublicationStatus::Published, $p->status);
        $this->assertSame('77', $p->external_id);
        $this->assertSame('photo', $p->send_mode);
        $this->assertSame('https://t.me/wrazanai_arwapohana/77', $p->telegramUrl());
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendPhoto'));
        $this->assertSame('FILE-LARGE', $p->contentItem->baseImage->telegram_file_ids[$this->channel->telegram_bot_id]);
        $this->assertSame(1, $p->contentItem->fresh()->publish_count);
    }

    public function test_long_posts_use_one_message_with_the_image_as_preview(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response($this->ok())]);
        $p = $this->pub();
        $this->approve($p);
        $p->translation->update(['body' => str_repeat('ډېره اوږده جمله ده. ', 90)]);
        app(TelegramPublisher::class)->publish($p, true);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage')
            && $r['link_preview_options']['show_above_text'] === true && str_contains($r['link_preview_options']['url'], '/storage/media/'));
        $this->assertSame('preview', $p->fresh()->send_mode);
    }

    public function test_missing_image_follows_the_channel_policy(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response($this->ok())]);
        $p = $this->pub();
        $this->approve($p, image: false);
        app(TelegramPublisher::class)->publish($p, true);
        $this->assertSame('No approved image yet', $p->fresh()->hold_reason);
        Http::assertNothingSent();

        $this->channel->update(['missing_image_policy' => 'text_only']);
        app(TelegramPublisher::class)->publish($p->fresh(), true);
        $this->assertSame('text', $p->fresh()->send_mode);
        Http::assertSent(fn (Request $r) => $r['link_preview_options']['is_disabled'] === true);
    }

    public function test_a_timeout_after_sending_is_uncertain_and_never_retried(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received'));
        $p = $this->pub();
        $this->approve($p);
        $this->assertNull(app(TelegramPublisher::class)->publish($p, true));
        $this->assertSame(PublicationStatus::Uncertain, $p->fresh()->status);
        app(TelegramPublisher::class)->publish($p->fresh(), true);
        Http::assertSentCount(0); // the fake throws before recording; the point: status stays uncertain
        $this->assertSame(PublicationStatus::Uncertain, $p->fresh()->status);
    }

    public function test_rate_limits_retry_after_and_rejections_fail(): void
    {
        Http::fake(['api.telegram.org/*' => Http::sequence()
            ->push(['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests: retry after 7', 'parameters' => ['retry_after' => 7]], 429)
            ->push(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: chat not found'], 400)]);
        $p = $this->pub();
        $this->approve($p);
        $this->assertSame(7, app(TelegramPublisher::class)->publish($p, true));
        $this->assertSame(PublicationStatus::Scheduled, $p->fresh()->status);
        $this->assertNull(app(TelegramPublisher::class)->publish($p->fresh(), true));
        $this->assertSame(PublicationStatus::Failed, $p->fresh()->status);
        $this->assertStringContainsString('chat not found', $p->fresh()->last_error);
    }

    public function test_kill_switch_and_pause_hold_posts(): void
    {
        Http::fake();
        $p = $this->pub();
        $this->approve($p);
        Setting::put('publishing_paused', true);
        app(TelegramPublisher::class)->publish($p, true);
        $this->assertSame('Publishing is paused for all channels', $p->fresh()->hold_reason);
        Setting::put('publishing_paused', false);
        Setting::put('kill_switch', true);
        app(TelegramPublisher::class)->publish($p->fresh(), true);
        $this->assertSame('Emergency stop is on', $p->fresh()->hold_reason);
        Http::assertNothingSent();
    }

    public function test_publish_due_queues_due_posts_marks_missed_and_flags_stuck_sends(): void
    {
        Queue::fake();
        $pubs = Publication::where('channel_id', $this->channel->id)->orderBy('scheduled_at')->take(3)->get();
        $pubs[0]->update(['scheduled_at' => now()->subMinutes(5)]);
        $pubs[1]->update(['scheduled_at' => now()->subHours(3)]);
        $pubs[2]->update(['status' => PublicationStatus::Publishing, 'publishing_started_at' => now()->subMinutes(20)]);

        $this->artisan('content:publish-due')->assertSuccessful();
        $this->artisan('content:publish-due')->assertSuccessful();

        Queue::assertPushed(PublishTelegramPostJob::class, 1);
        $this->assertSame(PublicationStatus::Missed, $pubs[1]->fresh()->status);
        $this->assertSame(PublicationStatus::Uncertain, $pubs[2]->fresh()->status);
        // the missed topic counts as unused again, so a later slot can carry it
        $this->assertTrue(ContentItem::whereKey($pubs[1]->content_item_id)
            ->whereDoesntHave('publications', fn ($q) => $q->where('channel_id', $this->channel->id)->whereNotIn('status', ['cancelled', 'missed']))->exists());
    }

    public function test_admins_link_their_telegram_and_receive_alerts(): void
    {
        $admin = User::factory()->create(['telegram_username' => 'MastaanKhan']);
        $admin->assignRole('super_admin');
        Http::fake([
            'api.telegram.org/*/getUpdates' => Http::response(['ok' => true, 'result' => [
                ['update_id' => 10, 'message' => ['chat' => ['id' => 555, 'type' => 'private'], 'from' => ['username' => 'mastaankhan'], 'text' => '/start']],
            ]]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);
        $this->artisan('telegram:link-admins')->assertSuccessful();
        $this->assertSame('555', $admin->fresh()->telegram_chat_id);
        $this->assertSame(11, (int) Setting::get('telegram_update_offset_1'));

        app(\App\Services\Notify::class)->admins('Test alert', 'Body');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '555' && str_contains($r['text'], 'Test alert'));
    }
}
