<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteIntegration extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'app_password' => 'encrypted',
            'enabled' => 'boolean',
            'auto_apply_low_risk' => 'boolean',
            'auto_publish' => 'boolean',
            'auto_internal_links' => 'boolean',
            'auto_schema' => 'boolean',
            'auto_submit_index' => 'boolean',
            'last_checked_at' => 'datetime',
        ];
    }

    public function isConfigured(): bool
    {
        return filled($this->base_url) && filled($this->username) && filled($this->app_password);
    }
}
