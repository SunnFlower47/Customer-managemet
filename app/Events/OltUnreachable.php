<?php

namespace App\Events;

use App\Models\Olt;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OltUnreachable
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Olt $olt,
        public string $reason = ''
    ) {
    }
}
