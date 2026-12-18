<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GscSearchAnalytic extends Model
{
    protected $guarded = ['id'];

    protected $table = 'gsc_search_analytics';

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'is_demo' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }
}
