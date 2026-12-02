<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Key/value settings editable from the admin panel. Defaults live in config/automation.php. */
class Setting extends Model
{
    protected $table = 'system_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            $all = Cache::rememberForever('system_settings', fn () => static::pluck('value', 'key')->all());
        } catch (Throwable) {
            $all = [];
        }

        return array_key_exists($key, $all) ? $all[$key] : config("automation.defaults.$key", $default);
    }

    public static function put(string $key, mixed $value, string $group = 'general'): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value, 'group' => $group]);
        Cache::forget('system_settings');
    }
}
