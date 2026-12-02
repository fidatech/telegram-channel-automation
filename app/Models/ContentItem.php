<?php

namespace App\Models;

use App\Enums\ContentStatus;
use App\Enums\ImageState;
use App\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One canonical topic (DP-000001) with its localized versions, image prompt and media. */
class ContentItem extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'references' => 'array',
            'video' => 'array',
            'is_fictional' => 'boolean',
            'evergreen' => 'boolean',
            'status' => ContentStatus::class,
            'last_published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ContentItem $item) {
            $item->topic_normalized = TextNormalizer::normalize($item->topic);
            $item->topic_hash = hash('sha256', $item->topic_normalized);
        });
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'subcategory_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(ContentTranslation::class);
    }

    public function translation(string $suffix): ?ContentTranslation
    {
        return $this->translations->first(fn ($t) => $t->language?->suffix === strtoupper($suffix));
    }

    public function imagePrompt(): HasOne
    {
        return $this->hasOne(ImagePrompt::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(MediaAsset::class);
    }

    public function baseImage(): HasOne
    {
        return $this->hasOne(MediaAsset::class)->where('variant', 'BASE')->latestOfMany();
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }

    public function versions(): MorphMany
    {
        return $this->morphMany(ContentVersion::class, 'versionable');
    }

    public function imageState(): ImageState
    {
        $base = $this->relationLoaded('baseImage') ? $this->baseImage : $this->baseImage()->first();
        if ($base) {
            return $base->status === 'approved' ? ImageState::Approved : ImageState::PendingApproval;
        }
        $prompt = $this->relationLoaded('imagePrompt') ? $this->imagePrompt : $this->imagePrompt()->first();

        return $prompt ? ImageState::PromptReady : ImageState::Missing;
    }

    public function isFullyApproved(): bool
    {
        return $this->status === ContentStatus::Approved
            && $this->translations->every(fn ($t) => $t->status === ContentStatus::Approved);
    }
}
