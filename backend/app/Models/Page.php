<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'redirect_chain' => 'array',
            'h1' => 'array',
            'headings' => 'array',
            'images' => 'array',
            'internal_links' => 'array',
            'external_links' => 'array',
            'hreflang' => 'array',
            'in_sitemap' => 'boolean',
            'robots_blocked' => 'boolean',
            'is_important' => 'boolean',
            'last_crawled_at' => 'datetime',
        ];
    }
}
