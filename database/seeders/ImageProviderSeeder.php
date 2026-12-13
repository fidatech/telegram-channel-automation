<?php

namespace Database\Seeders;

use App\Models\ImageProvider;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Free image provider presets, added once (this seeder runs on every deploy; a preset deleted in the panel is not
 * re-added). AI Horde works without an account; Cloudflare Workers AI needs a free account ID and API token.
 */
class ImageProviderSeeder extends Seeder
{
    public function run(bool $force = false): void
    {
        // Tests start without real providers (no network calls); ImageProviderAdaptersTest runs this seeder itself.
        if ((app()->runningUnitTests() && ! $force) || Setting::get('image_provider_presets_v1')) {
            return;
        }
        if (! ImageProvider::where('driver', 'cloudflare')->exists()) {
            ImageProvider::create([
                'name' => 'Cloudflare Workers AI — free daily allowance',
                'driver' => 'cloudflare', 'model' => '@cf/black-forest-labs/flux-1-schnell', 'settings' => ['steps' => 4],
                'is_free' => true, 'cost_per_image' => 0, 'enabled' => false, // turn on after adding the Account ID and API token
                'priority' => 1, 'max_concurrency' => 2, 'daily_quota' => 150, 'timeout_seconds' => 120,
            ]);
        }
        if (! ImageProvider::where('driver', 'aihorde')->exists()) {
            ImageProvider::create([
                'name' => 'AI Horde — free volunteer network',
                'driver' => 'aihorde', 'model' => 'AlbedoBase XL (SDXL)', 'settings' => ['steps' => 25],
                'is_free' => true, 'cost_per_image' => 0, 'enabled' => true,
                'priority' => 5, 'max_concurrency' => 1, 'daily_quota' => 50, 'timeout_seconds' => 270,
            ]);
        }
        Setting::put('image_provider_presets_v1', true);
    }
}
