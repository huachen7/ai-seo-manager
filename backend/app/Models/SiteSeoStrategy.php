<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteSeoStrategy extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'goals_json' => 'array',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
        ];
    }
}
