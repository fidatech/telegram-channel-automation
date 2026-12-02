<?php

namespace App\Models;

use App\Enums\ContentStatus;
use App\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A localized post (DP-000001-PS). */
class ContentTranslation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
            'status' => ContentStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ContentTranslation $t) {
            $text = implode("\n", array_filter([$t->title, $t->hook, $t->body, $t->takeaway]));
            $t->content_hash = hash('sha256', TextNormalizer::normalize($text));
            $t->word_count = TextNormalizer::wordCount($text);
        });
    }

    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }

    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function versions(): MorphMany
    {
        return $this->morphMany(ContentVersion::class, 'versionable');
    }

    /** Keep the previous text before an edit. */
    public function snapshot(?string $reason = null): void
    {
        $this->versions()->create([
            'revision' => $this->revision,
            'data' => $this->only(['title', 'hook', 'body', 'takeaway', 'call_to_action', 'hashtags']),
            'reason' => $reason,
            'user_id' => auth()->id(),
        ]);
    }
}
