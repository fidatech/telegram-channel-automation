<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImageGenerationCampaign extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'replace_existing' => 'boolean', 'auto_approve' => 'boolean', 'allow_fallback' => 'boolean',
            'allow_unknown_cost' => 'boolean', 'budget' => 'decimal:4', 'estimated_cost' => 'decimal:4',
            'actual_cost' => 'decimal:4', 'finished_at' => 'datetime',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ImageProvider::class, 'image_provider_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ImageGenerationTask::class);
    }

    public function counts(): array
    {
        return $this->tasks()->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')->all();
    }

    /** Marks the campaign completed when no task is left to do. */
    public function refreshStatus(): void
    {
        if (in_array($this->status, ['running'], true)
            && ! $this->tasks()->whereIn('status', ['pending', 'processing', 'waiting_quota'])->exists()) {
            $this->update(['status' => 'completed', 'finished_at' => now()]);
        }
    }
}
