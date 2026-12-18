<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiTrace extends Model
{
    protected $guarded = [];

    public $incrementing = false;
    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'is_demo' => 'boolean',
        ];
    }
}
