<?php

namespace App\Services\Images;

use App\Jobs\GenerateImageJob;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\ImageGenerationAttempt;
use App\Models\ImageGenerationCampaign;
use App\Models\ImageGenerationTask;
use App\Models\ImageProvider;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Services\Media\MediaStore;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Campaigns of 1–100 topics (or the daily run). One task per canonical topic: Pashto and Dari share the image.
 * Every request passes BudgetGuard; per-provider concurrency is limited with cache locks; failures retry with
 * back-off and can fall back to the next enabled provider (never silently to a paid one when not allowed).
 */
class ImageGenerationService
{
    public const MAX_PER_CAMPAIGN = 100;

    public const MAX_ATTEMPTS = 3;

    public function __construct(
        private ProviderFactory $factory,
        private BudgetGuard $guard,
        private ImageProcessor $processor,
        private MediaStore $store,
    ) {}

    /** What a campaign would do — shown before confirming. */
    public function estimate(Collection $items, ImageProvider $provider, bool $replace, int $variations = 1): array
    {
        $items = $items->unique('id')->values();
        $existing = MediaAsset::whereIn('content_item_id', $items->pluck('id'))->where('variant', 'BASE')->pluck('content_item_id')->unique();
        $todo = $replace ? $items->count() : $items->count() - $existing->count();
        $requests = $todo * $variations;

        return [
            'topics' => $items->count(),
            'missing' => $items->count() - $existing->count(),
            'existing' => $existing->count(),
            'skipped' => $replace ? 0 : $existing->count(),
            'requests' => $requests,
            'cost' => $provider->is_free ? 0.0 : ($provider->cost_per_image === null ? null : round((float) $provider->cost_per_image * $requests, 4)),
            'remaining_quota' => $this->guard->remaining($provider),
            'too_many' => $items->count() > self::MAX_PER_CAMPAIGN,
        ];
    }

    /** @param  Collection<int, ContentItem>  $items */
    public function createCampaign(Collection $items, ImageProvider $provider, array $o = [], string $trigger = 'manual'): ImageGenerationCampaign
    {
        $items = $items->unique('id')->values();
        if ($items->isEmpty()) {
            throw new RuntimeException('No posts selected.');
        }
        if ($items->count() > self::MAX_PER_CAMPAIGN) {
            throw new RuntimeException('A campaign can contain at most '.self::MAX_PER_CAMPAIGN.' topics.');
        }
        $campaign = new ImageGenerationCampaign([
            'brand_id' => $items->first()->brand_id,
            'name' => $o['name'] ?? ucfirst($trigger).' — '.$items->count().' topics — '.now(Setting::get('timezone', 'Asia/Kabul'))->format('j M H:i'),
            'trigger' => $trigger,
            'image_provider_id' => $provider->id,
            'model' => $o['model'] ?? null,
            'size' => $o['size'] ?? Setting::get('default_image_size', '1080x1080'),
            'variations' => max(1, min(4, (int) ($o['variations'] ?? 1))),
            'prompt_suffix' => $o['prompt_suffix'] ?? null,
            'replace_existing' => (bool) ($o['replace'] ?? false),
            'auto_approve' => (bool) ($o['auto_approve'] ?? Setting::get('image_auto_approve', false)),
            'allow_fallback' => (bool) ($o['allow_fallback'] ?? true),
            'allow_unknown_cost' => (bool) ($o['allow_unknown_cost'] ?? false),
            'budget' => $o['budget'] ?? null,
            'user_id' => auth()->id(),
        ]);
        $reason = $this->guard->check($provider, $campaign, $trigger === 'daily', $campaign->variations);
        if (in_array($reason, ['kill_switch', 'disabled', 'paid_not_allowed', 'unknown_cost'], true)) {
            throw new RuntimeException(BudgetGuard::MESSAGES[$reason]);
        }
        $est = $this->estimate($items, $provider, $campaign->replace_existing, $campaign->variations);
        $campaign->estimated_cost = $est['cost'];

        DB::transaction(function () use ($campaign, $items, $provider) {
            $campaign->save();
            $hasImage = MediaAsset::whereIn('content_item_id', $items->pluck('id'))->where('variant', 'BASE')->pluck('content_item_id')->flip();
            foreach ($items as $item) {
                $skip = ! $campaign->replace_existing && isset($hasImage[$item->id]);
                $noPrompt = ! $item->imagePrompt;
                $campaign->tasks()->create([
                    'content_item_id' => $item->id,
                    'image_provider_id' => $provider->id,
                    'status' => $skip || $noPrompt ? 'skipped' : 'pending',
                    'last_error' => $noPrompt ? 'No image prompt' : ($skip ? 'Already has an image' : null),
                ]);
            }
        });
        AuditLog::record('images.campaign_created', $campaign, ['topics' => $items->count(), 'provider' => $provider->name, 'estimate' => $est['cost']]);
        $this->dispatchPending($campaign);
        $campaign->refreshStatus();

        return $campaign;
    }

    public function dispatchPending(ImageGenerationCampaign $campaign, array $statuses = ['pending']): int
    {
        $n = 0;
        $campaign->tasks()->whereIn('status', $statuses)->orderBy('id')->each(function (ImageGenerationTask $t) use (&$n) {
            $t->update(['status' => 'pending']);
            GenerateImageJob::dispatch($t->id)->onQueue('images');
            $n++;
        });

        return $n;
    }

    public function pause(ImageGenerationCampaign $c): void
    {
        $c->update(['status' => 'paused']);
    }

    public function resume(ImageGenerationCampaign $c): int
    {
        $c->update(['status' => 'running', 'finished_at' => null]);
        $n = $this->dispatchPending($c, ['pending', 'paused', 'waiting_quota']);
        $c->refreshStatus();

        return $n;
    }

    public function cancel(ImageGenerationCampaign $c): void
    {
        $c->tasks()->whereIn('status', ['pending', 'paused', 'waiting_quota'])->update(['status' => 'cancelled']);
        $c->update(['status' => 'cancelled', 'finished_at' => now()]);
    }

    public function retryFailed(ImageGenerationCampaign $c): int
    {
        $c->tasks()->where('status', 'failed')->update(['attempts' => 0, 'last_error' => null]);
        $c->update(['status' => 'running', 'finished_at' => null]);
        $n = $this->dispatchPending($c, ['failed']);
        $c->refreshStatus();

        return $n;
    }

    public function switchProvider(ImageGenerationCampaign $c, ImageProvider $provider): int
    {
        $c->update(['image_provider_id' => $provider->id, 'model' => null]);

        return $c->tasks()->whereIn('status', ['pending', 'paused', 'waiting_quota', 'failed'])->update(['image_provider_id' => $provider->id]);
    }

    /**
     * Runs one task. Returns seconds to wait before trying again (job release), or null when done for now.
     */
    public function run(int $taskId): ?int
    {
        $lock = Cache::lock("image-task-$taskId", 600);
        if (! $lock->get()) {
            return 30; // another worker has it
        }
        try {
            $task = ImageGenerationTask::with(['campaign', 'contentItem.imagePrompt', 'contentItem.brand', 'provider'])->find($taskId);
            if (! $task || ! in_array($task->status, ['pending', 'processing', 'waiting_quota'], true)) {
                return null;
            }
            $campaign = $task->campaign;
            if ($campaign->status === 'paused') {
                $task->update(['status' => 'paused']);

                return null;
            }
            if ($campaign->status === 'cancelled') {
                $task->update(['status' => 'cancelled']);

                return null;
            }
            $provider = $task->provider ?? $campaign->provider;
            if (! $provider) {
                return $this->fail($task, 'No provider');
            }
            $images = $campaign->variations;

            if ($reason = $this->guard->check($provider, $campaign, $campaign->trigger === 'daily', $images)) {
                $this->logAttempt($task, $provider, null, $reason === 'quota' ? 'quota' : 'budget', BudgetGuard::MESSAGES[$reason]);
                if ($this->fallback($task, $provider)) {
                    return null; // a new job was queued for the fallback provider
                }
                if (in_array($reason, ['quota', 'budget'], true)) {
                    $task->update(['status' => 'waiting_quota', 'last_error' => BudgetGuard::MESSAGES[$reason]]);
                    $campaign->refreshStatus();

                    return null; // images:resume picks these up when quotas reset
                }

                return $this->fail($task, BudgetGuard::MESSAGES[$reason]);
            }

            $slot = $this->acquireSlot($provider);
            if (! $slot) {
                return 15;
            }
            try {
                $task->update(['status' => 'processing']);
                $this->generate($task, $provider, $images);
            } finally {
                $slot->release();
            }

            return null;
        } catch (ProviderException $e) {
            $task->refresh();
            $task->increment('attempts');
            $task->update(['last_error' => $e->getMessage(), 'status' => 'pending']);
            if ($e->kind === 'quota' || ! $e->retryable() || $task->attempts >= self::MAX_ATTEMPTS) {
                if ($this->fallback($task, $task->provider)) {
                    return null;
                }
                if ($e->kind === 'quota') {
                    $task->update(['status' => 'waiting_quota']);
                    $task->campaign->refreshStatus();

                    return null;
                }

                return $this->fail($task, $e->getMessage());
            }

            return [30, 120, 600][min($task->attempts - 1, 2)];
        } catch (Throwable $e) {
            Log::error('Image task failed', ['task' => $taskId, 'error' => $e->getMessage()]);
            isset($task) && $this->fail($task, $e->getMessage());

            return null;
        } finally {
            $lock->release();
        }
    }

    private function generate(ImageGenerationTask $task, ImageProvider $provider, int $images): void
    {
        $item = $task->contentItem;
        $prompt = $item->imagePrompt;
        $campaign = $task->campaign;
        $adapter = $this->factory->make($provider);
        $model = $campaign->model ?: ($provider->model ?: $adapter->defaultModel());
        [$w, $h] = ImageProcessor::size($campaign->size ?: $prompt->resolution);
        [$gw, $gh] = ImageProcessor::generationSize($w, $h);
        $text = trim(implode("\n\n", array_filter([$prompt->prompt, $item->brand?->settings['image_instructions'] ?? null, $campaign->prompt_suffix])));
        $hash = hash('sha256', implode('|', [$provider->id, $model, $prompt->revision, $w.'x'.$h, $text]));
        $task->update(['request_hash' => $hash, 'prompt_revision' => $prompt->revision]);
        $ratio = $prompt->aspect_ratio ?: '1:1';
        $cost = $provider->is_free ? 0.0 : ($provider->cost_per_image === null ? null : (float) $provider->cost_per_image);

        $first = null;
        for ($v = 0; $v < $images; $v++) {
            $started = microtime(true);
            $result = $adapter->generate(new ImageRequest($text, $prompt->negative_prompt, $model, $gw, $gh, $ratio, $images > 1 ? random_int(1, 2 ** 31) : null));
            $this->logAttempt($task, $provider, $model, 'success', null, $cost, (int) ((microtime(true) - $started) * 1000), $result->requestId);
            $campaign->increment('actual_cost', $result->reportedCost ?? $cost ?? 0);

            $tmp = tempnam(sys_get_temp_dir(), 'gen');
            file_put_contents($tmp, $this->processor->fit($result->bytes, $w, $h));
            try {
                $asset = $this->store->storeFile($item, $tmp, 'BASE', 'provider', $campaign->auto_approve && $v === 0);
            } finally {
                @unlink($tmp);
            }
            $asset->update(['image_provider_id' => $provider->id, 'model' => $model, 'provider_request_id' => $result->requestId,
                'cost' => $result->reportedCost ?? $cost, 'prompt_snapshot' => $text]);
            $first ??= $asset;
        }
        $task->update(['status' => 'generated', 'media_asset_id' => $first?->id, 'last_error' => null]);
        $campaign->refreshStatus();
    }

    /** Moves a task to the next enabled provider that is allowed right now. */
    private function fallback(ImageGenerationTask $task, ?ImageProvider $current): ?ImageProvider
    {
        $campaign = $task->campaign;
        if (! $campaign->allow_fallback || ! Setting::get('image_fallback_enabled', true)) {
            return null;
        }
        $tried = ImageGenerationAttempt::where('image_generation_task_id', $task->id)->pluck('image_provider_id')->push($current?->id)->filter()->unique();
        $next = ImageProvider::where('enabled', true)->whereNotIn('id', $tried)->orderBy('priority')->get()
            ->first(fn (ImageProvider $p) => $this->guard->check($p, $campaign, true, $campaign->variations) === null);
        // automatic=true above: a fallback never switches to a paid provider unless automatic paid generation is allowed.
        if (! $next) {
            return null;
        }
        $task->update(['image_provider_id' => $next->id, 'status' => 'pending', 'attempts' => 0]);
        AuditLog::record('images.fallback', $task, ['from' => $current?->name, 'to' => $next->name]);
        GenerateImageJob::dispatch($task->id)->onQueue('images');

        return $next;
    }

    private function acquireSlot(ImageProvider $p)
    {
        for ($i = 0; $i < max(1, (int) $p->max_concurrency); $i++) {
            $lock = Cache::lock("image-provider-{$p->id}-slot-$i", max(60, (int) $p->timeout_seconds + 30));
            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    private function fail(ImageGenerationTask $task, string $error): ?int
    {
        $task->update(['status' => 'failed', 'last_error' => mb_substr($error, 0, 1000)]);
        $task->campaign->refreshStatus();
        app(\App\Services\Notify::class)->imageFailure($task, $error);

        return null;
    }

    private function logAttempt(ImageGenerationTask $task, ImageProvider $p, ?string $model, string $outcome, ?string $error = null, ?float $cost = null, ?int $ms = null, ?string $requestId = null): void
    {
        ImageGenerationAttempt::create([
            'image_generation_task_id' => $task->id,
            'image_provider_id' => $p->id,
            'model' => $model,
            'outcome' => $outcome,
            'cost' => $outcome === 'success' ? $cost : null,
            'duration_ms' => $ms,
            'provider_request_id' => $requestId,
            'error' => $error ? mb_substr($error, 0, 1000) : null,
        ]);
    }
}
