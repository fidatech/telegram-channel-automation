<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentImport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['report' => 'array'];
    }
}
