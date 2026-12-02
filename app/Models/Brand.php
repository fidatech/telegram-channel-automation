<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Brand extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['colors' => 'array', 'settings' => 'array', 'is_active' => 'boolean'];
    }

    public function languages(): BelongsToMany
    {
        return $this->belongsToMany(Language::class)->withPivot(['display_name', 'signature', 'default_hashtags']);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function contentItems(): HasMany
    {
        return $this->hasMany(ContentItem::class);
    }

    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class);
    }

    /** DP + 1 → DP-000001 */
    public function canonicalCode(int $number): string
    {
        return sprintf('%s-%06d', $this->code_prefix, $number);
    }
}
