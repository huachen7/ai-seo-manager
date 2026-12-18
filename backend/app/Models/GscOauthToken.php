<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GscOauthToken extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'datetime',
            'last_refreshed_at' => 'datetime',
            'destroyed_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }
}
