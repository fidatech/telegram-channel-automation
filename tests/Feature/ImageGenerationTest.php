<?php

namespace Tests\Feature;

use App\Jobs\GenerateImageJob;
use App\Models\ContentItem;
use App\Models\ImageGenerationTask;
use App\Models\ImageProvider;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Services\Images\ImageGenerationService;
use App\Services\Images\Providers\FakeProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ImageGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private ImageGenerationService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Queue::fake();
        FakeProvider::$failures = [];
        FakeProvider::$calls = 0;
        $this->artisan('content:import', ['path' => base_path('content-library/validated/batch-0001.jsonl')]);
        $this->svc = app(ImageGenerationService::class);
    }

    private function provider(array $attrs = []): ImageProvider
    {
        return ImageProvider::create($attrs + ['name' => 'Fake', 'driver' => 'fake', 'enabled' => true, 'is_free' => true, 'priority' => 1, 'max_concurrency' => 2]);
    }

    private function items(int $n)
    {
        return ContentItem::with('imagePrompt')->orderBy('code')->limit($n)->get();
    }

    private function runAll(): void
    {
        foreach (ImageGenerationTask::where('status', 'pending')->pluck('id') as $id) {
            $this->svc->run($id);
        }
    }

    public function test_a_campaign_generates_one_shared_image_per_topic(): void
    {
        $c = $this->svc->createCampaign($this->items(3), $this->provider(), ['auto_approve' => true, 'size' => '1080x1350']);
        Queue::assertPushed(GenerateImageJob::class, 3);
        $this->runAll();
        $c->refresh();
        $this->assertSame('completed', $c->status);
        $this->assertSame(['generated' => 3], $c->counts());
        $asset = ContentItem::orderBy('code')->first()->baseImage;
        $this->assertSame([1080, 1350, 'approved', 'provider'], [$asset->width, $asset->height, $asset->status, $asset->source]);
        Storage::disk('public')->assertExists($asset->path);
    }

    public function test_existing_images_are_skipped_unless_replacing_and_limit_is_100(): void
    {
        $p = $this->provider();
        $this->svc->createCampaign($this->items(1), $p);
        $this->runAll();
        $c = $this->svc->createCampaign($this->items(2), $p);
        $this->assertSame(['pending' => 1, 'skipped' => 1], collect($c->counts())->sortKeys()->all());
        $this->expectException(RuntimeException::class);
        $one = $this->items(1)->first();
        $this->svc->createCampaign(collect(range(1, 101))->map(fn ($i) => (clone $one)->forceFill(['id' => $i])), $p);
    }

    public function test_a_task_is_never_sent_twice(): void
    {
        $this->svc->createCampaign($this->items(1), $this->provider());
        $id = ImageGenerationTask::value('id');
        $this->svc->run($id);
        $this->svc->run($id);
        $this->assertSame(1, FakeProvider::$calls);
    }

    public function test_kill_switch_paid_and_unknown_price_rules(): void
    {
        Setting::put('kill_switch', true);
        try {
            $this->svc->createCampaign($this->items(1), $this->provider());
            $this->fail('kill switch ignored');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('emergency stop', $e->getMessage());
        }
        Setting::put('kill_switch', false);

        $paidUnknown = $this->provider(['name' => 'Paid', 'is_free' => false, 'cost_per_image' => null]);
        $this->expectExceptionMessage('price of this paid provider is unknown');
        $this->svc->createCampaign($this->items(1), $paidUnknown);
    }

    public function test_daily_runs_never_use_paid_providers_unless_allowed(): void
    {
        $paid = $this->provider(['name' => 'Paid', 'is_free' => false, 'cost_per_image' => 0.003]);
        $this->expectExceptionMessage('Automatic paid generation is off');
        $this->svc->createCampaign($this->items(1), $paid, [], 'daily');
    }

    public function test_quota_waits_or_falls_back_to_the_next_free_provider(): void
    {
        $first = $this->provider(['name' => 'Free A', 'daily_quota' => 1]);
        $this->svc->createCampaign($this->items(2), $first, ['allow_fallback' => false]);
        $this->runAll();
        $this->assertSame(['generated' => 1, 'waiting_quota' => 1], collect(ImageGenerationTask::pluck('status')->countBy())->sortKeys()->all());

        $second = $this->provider(['name' => 'Free B', 'priority' => 2]);
        $paid = $this->provider(['name' => 'Paid C', 'priority' => 0, 'is_free' => false, 'cost_per_image' => 0.01]);
        $c = $this->svc->createCampaign(ContentItem::orderBy('code')->skip(2)->limit(1)->get(), $first);
        $task = $c->tasks()->first();
        $this->svc->run($task->id);
        $task->refresh();
        $this->assertSame($second->id, $task->image_provider_id, 'falls back to the free provider, not the paid one');
        $this->svc->run($task->id);
        $this->assertSame('generated', $task->fresh()->status);
    }

    public function test_budgets_stop_paid_generation(): void
    {
        $paid = $this->provider(['is_free' => false, 'cost_per_image' => 0.05, 'daily_budget' => 0.06]);
        $this->svc->createCampaign($this->items(2), $paid, ['allow_fallback' => false]);
        $this->runAll();
        $this->assertSame(1, ImageGenerationTask::where('status', 'generated')->count());
        $this->assertSame(1, ImageGenerationTask::where('status', 'waiting_quota')->count());
    }

    public function test_transient_errors_retry_then_fail_and_content_errors_fail_at_once(): void
    {
        FakeProvider::$failures = ['transient', 'transient', 'transient'];
        $this->svc->createCampaign($this->items(1), $this->provider(), ['allow_fallback' => false]);
        $id = ImageGenerationTask::value('id');
        $this->assertSame(30, $this->svc->run($id));
        $this->assertSame(120, $this->svc->run($id));
        $this->assertNull($this->svc->run($id));
        $this->assertSame('failed', ImageGenerationTask::find($id)->status);

        FakeProvider::$failures = ['content'];
        $c = $this->svc->createCampaign(ContentItem::orderBy('code')->skip(1)->limit(1)->get(), ImageProvider::first(), ['allow_fallback' => false]);
        $this->svc->run($c->tasks()->value('id'));
        $this->assertSame('failed', $c->tasks()->value('status'));
    }

    public function test_pause_resume_cancel(): void
    {
        $c = $this->svc->createCampaign($this->items(3), $this->provider());
        $this->svc->pause($c);
        $this->runAll();
        $this->assertSame(['paused' => 3], $c->counts());
        $this->svc->resume($c);
        $first = $c->tasks()->value('id');
        $this->svc->run($first);
        $this->svc->cancel($c->fresh());
        $this->assertSame(['cancelled' => 2, 'generated' => 1], collect($c->counts())->sortKeys()->all());
        $this->assertSame(1, MediaAsset::count(), 'images made before cancelling are kept');
    }

    public function test_daily_command_respects_the_setting_and_only_takes_missing_images(): void
    {
        $this->provider();
        $this->artisan('content:schedule', ['--days' => 3]);
        $this->artisan('images:generate-upcoming')->expectsOutputToContain('off');
        Setting::put('automatic_image_generation', true);
        $this->artisan('images:generate-upcoming', ['--max' => 5])->assertSuccessful();
        $this->assertSame(5, ImageGenerationTask::count());
        $this->assertSame('daily', ImageGenerationTask::first()->campaign->trigger);
    }

    public function test_free_provider_presets_are_added_once(): void
    {
        $this->assertSame(0, ImageProvider::count(), 'tests start without real providers');
        (new \Database\Seeders\ImageProviderSeeder)->run(force: true);
        $this->assertEqualsCanonicalizing(['cloudflare', 'aihorde'], ImageProvider::pluck('driver')->all());
        $this->assertTrue(ImageProvider::where('driver', 'aihorde')->value('enabled'));
        $this->assertFalse(ImageProvider::where('driver', 'cloudflare')->value('enabled'), 'needs a key first');
        $this->assertTrue(ImageProvider::get()->every(fn ($p) => $p->is_free && (float) $p->cost_per_image === 0.0));

        ImageProvider::where('driver', 'aihorde')->delete(); // deleted in the panel: not re-added on the next deploy
        (new \Database\Seeders\ImageProviderSeeder)->run(force: true);
        $this->assertSame(1, ImageProvider::count());
    }
}
