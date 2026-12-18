<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Competitor extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'h1' => 'array',
            'has_schema' => 'boolean',
            'last_checked_at' => 'datetime',
        ];
    }
}
