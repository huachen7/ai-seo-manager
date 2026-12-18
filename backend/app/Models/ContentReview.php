<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentReview extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rule_findings' => 'array',
            'reviewer_findings' => 'array',
            'self_review_accepted' => 'boolean',
        ];
    }
}
