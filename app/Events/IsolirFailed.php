<?php

namespace App\Events;

use App\Models\Pelanggan;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class IsolirFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Pelanggan $pelanggan,
        public string $action,
        public string $reason,
        public string $errorMessage,
        public mixed $actor = null
    ) {
    }
}
