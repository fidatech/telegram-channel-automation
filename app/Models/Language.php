<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Language extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function isRtl(): bool
    {
        return $this->direction === 'rtl';
    }

    public static function bySuffix(string $suffix): ?self
    {
        return static::where('suffix', strtoupper($suffix))->first();
    }
}
