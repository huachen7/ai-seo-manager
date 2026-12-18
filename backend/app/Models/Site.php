<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Site extends Model
{
    protected $guarded = ['id'];

    public function settings(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(SiteSetting::class);
    }

    public function members(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SiteMember::class);
    }

    public function gscProperty(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(GscProperty::class, 'gsc_property_id');
    }

    protected function casts(): array
    {
        return [
            'level3_enabled' => 'boolean',
            'auto_publish_enabled' => 'boolean',
            'prefer_https' => 'boolean',
            'prefer_www' => 'boolean',
            'is_fixture' => 'boolean',
            'gsc_demo' => 'boolean',
        ];
    }
}
