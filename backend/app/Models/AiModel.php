<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiModel extends Model
{
    protected $guarded = ['id'];

    public function provider(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }

    protected function casts(): array
    {
        return [
            'supports_json' => 'boolean',
            'supports_tools' => 'boolean',
            'supports_vision' => 'boolean',
            'verified_capabilities' => 'boolean',
            'enabled' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }
}
