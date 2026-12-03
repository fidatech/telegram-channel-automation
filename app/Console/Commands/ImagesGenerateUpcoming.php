<?php

namespace App\Console\Commands;

use App\Models\ImageProvider;
use App\Models\Setting;
use App\Services\Images\ImageGenerationService;
use App\Services\Scheduling\UpcomingSelector;
use Illuminate\Console\Command;
use Throwable;

class ImagesGenerateUpcoming extends Command
{
    protected $signature = 'images:generate-upcoming {--days= : Horizon (default: setting, 7)} {--max= : Cap (default: setting, 42)} {--force : Run even if automatic generation is off}';

    protected $description = 'Daily run: generate the missing base images for the next days of publications';

    public function handle(UpcomingSelector $selector, ImageGenerationService $service): int
    {
        if (! Setting::get('automatic_image_generation', false) && ! $this->option('force')) {
            $this->line('Automatic image generation is off (Settings → Images).');

            return self::SUCCESS;
        }
        $provider = ImageProvider::find(Setting::get('default_image_provider_id'))
            ?? ImageProvider::where('enabled', true)->orderBy('priority')->first();
        if (! $provider) {
            $this->warn('No enabled image provider.');

            return self::SUCCESS;
        }
        $days = (int) ($this->option('days') ?? Setting::get('image_horizon_days', 7));
        $max = min(ImageGenerationService::MAX_PER_CAMPAIGN, (int) ($this->option('max') ?? Setting::get('daily_image_max', 42)));
        $tz = Setting::get('timezone', 'Asia/Kabul');
        $items = $selector->select('range', true, now($tz)->toDateString(), now($tz)->addDays($days)->toDateString(), $max, $tz);
        if ($items->isEmpty()) {
            $this->info('Every post in the next '.$days.' days already has an image.');

            return self::SUCCESS;
        }
        try {
            $c = $service->createCampaign($items, $provider, ['name' => 'Daily — '.$items->count().' topics'], 'daily');
            $this->info("Campaign #{$c->id}: {$items->count()} topics queued with {$provider->name}.");
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            app(\App\Services\Notify::class)->admins('Daily image run did not start', $e->getMessage(), 'warning', 'daily-images-'.now()->toDateString());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
