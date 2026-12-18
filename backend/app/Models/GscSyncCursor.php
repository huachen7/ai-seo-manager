<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GscSyncCursor extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cursor_date' => 'date',
        ];
    }
}
