<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $guarded = ['id'];

    protected $table = 'audit_logs';

    protected function casts(): array
    {
        return [
            'context' => 'array',
        ];
    }
}
