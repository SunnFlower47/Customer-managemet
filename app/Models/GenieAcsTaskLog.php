<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GenieAcsTaskLog extends Model
{
    protected $table = 'genieacs_task_logs';

    protected $fillable = [
        'onu_id',
        'user_id',
        'genieacs_device_id',
        'task_type',
        'genieacs_task_id',
        'status',
        'summary',
        'payload_redacted',
        'error_message',
        'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload_redacted' => 'array',
            'executed_at' => 'datetime',
        ];
    }

    public function onu(): BelongsTo
    {
        return $this->belongsTo(Onu::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
