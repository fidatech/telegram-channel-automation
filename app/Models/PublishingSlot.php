<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublishingSlot extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['formats' => 'array', 'weekdays' => 'array', 'is_active' => 'boolean'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }
}
