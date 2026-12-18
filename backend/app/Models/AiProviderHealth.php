<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiProviderHealth extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'opened_until' => 'datetime',
        ];
    }
}
