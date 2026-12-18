<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteVerification extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
        ];
    }
}
