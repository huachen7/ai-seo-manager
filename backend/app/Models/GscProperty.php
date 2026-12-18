<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GscProperty extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_demo' => 'boolean',
            'bound_at' => 'datetime',
            'unbound_at' => 'datetime',
        ];
    }
}
