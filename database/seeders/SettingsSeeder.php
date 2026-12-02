<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/** Stores the defaults from config/automation.php so they show (and can be edited) in the panel. */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('automation.defaults') as $key => $value) {
            if (! Setting::where('key', $key)->exists()) {
                Setting::put($key, $value, str_contains($key, 'image') ? 'images' : (str_contains($key, 'post') || str_contains($key, 'publish') ? 'publishing' : 'general'));
            }
        }
    }
}
