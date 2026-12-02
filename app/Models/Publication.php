<?php

namespace App\Models;

use App\Enums\PublicationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Publication extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'status' => PublicationStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (Publication $p) => $p->idempotency_key ??= (string) Str::uuid());
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }

    public function translation(): BelongsTo
    {
        return $this->belongsTo(ContentTranslation::class, 'content_translation_id');
    }

    public function attemptsLog(): HasMany
    {
        return $this->hasMany(PublicationAttempt::class);
    }
}
