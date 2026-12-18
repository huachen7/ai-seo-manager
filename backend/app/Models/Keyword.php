<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Keyword extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_predicted' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }
}
