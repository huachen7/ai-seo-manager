<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CrawlJob extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_fixture' => 'boolean',
            'stats_json' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
