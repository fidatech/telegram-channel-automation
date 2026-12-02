<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImageProvider extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'settings' => 'array',
            'is_free' => 'boolean',
            'enabled' => 'boolean',
            'cost_per_image' => 'decimal:4',
            'daily_budget' => 'decimal:2',
            'monthly_budget' => 'decimal:2',
        ];
    }
}
