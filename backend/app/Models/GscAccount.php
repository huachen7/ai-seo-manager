<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GscAccount extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_demo' => 'boolean',
        ];
    }
}
