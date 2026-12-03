<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImageGenerationTask extends Model
{
    protected $guarded = ['id'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(ImageGenerationCampaign::class, 'image_generation_campaign_id');
    }

    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ImageProvider::class, 'image_provider_id');
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }

    public function attemptsLog(): HasMany
    {
        return $this->hasMany(ImageGenerationAttempt::class);
    }
}
