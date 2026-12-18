<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteJobLock extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'acquired_at' => 'datetime',
            'heartbeat_at' => 'datetime',
        ];
    }
}
