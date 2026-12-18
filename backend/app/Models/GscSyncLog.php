<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GscSyncLog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_truncated' => 'boolean',
            'is_demo' => 'boolean',
            'date_from' => 'date',
            'date_to' => 'date',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
