<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImageGenerationAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cost' => 'decimal:4'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ImageProvider::class, 'image_provider_id');
    }
}
