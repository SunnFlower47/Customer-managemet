<?php

namespace App\Events;

use App\Models\IsolirLog;
use App\Models\Pelanggan;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PelangganUnisolated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Pelanggan $pelanggan,
        public IsolirLog $isolirLog,
        public string $reason,
        public mixed $actor = null
    ) {
    }
}
