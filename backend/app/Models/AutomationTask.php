<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutomationTask extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'baseline_metrics' => 'array',
            'after_metrics' => 'array',
            'observation_until' => 'datetime',
            'applied_to_origin' => 'boolean',
            'rollback_supported' => 'boolean',
        ];
    }
}
