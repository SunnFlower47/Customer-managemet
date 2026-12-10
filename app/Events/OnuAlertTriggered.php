<?php

namespace App\Events;

use App\Models\Onu;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OnuAlertTriggered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Onu $onu,
        public string $eventType,
        public ?string $oldStatus = null,
        public ?string $newStatus = null
    ) {
    }
}
