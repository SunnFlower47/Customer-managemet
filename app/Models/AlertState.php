<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertState extends Model
{
    protected $fillable = [
        'key',
        'status',
        'counter',
        'first_seen_at',
        'last_seen_at',
        'last_sent_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'counter' => 'integer',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'meta' => 'array',
        ];
    }
}
