<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentDraft extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'auto_publish' => 'boolean',
            'is_demo' => 'boolean',
            'human_confirmed_at' => 'datetime',
        ];
    }
}
