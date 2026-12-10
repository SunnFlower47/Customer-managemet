<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IsolirLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'pelanggan_id',
        'mikrotik_id',
        'pppoe_username',
        'action',
        'mode',
        'previous_profile',
        'previous_disabled',
        'applied_profile',
        'reason',
        'actor_type',
        'actor_id',
        'actor_name',
        'status',
        'error_message',
        'isolated_at',
        'unisolated_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_disabled' => 'boolean',
            'isolated_at' => 'datetime',
            'unisolated_at' => 'datetime',
        ];
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class);
    }

    public function mikrotik(): BelongsTo
    {
        return $this->belongsTo(Mikrotik::class);
    }
}
