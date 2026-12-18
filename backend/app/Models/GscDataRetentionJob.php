<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GscDataRetentionJob extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purge_after' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
