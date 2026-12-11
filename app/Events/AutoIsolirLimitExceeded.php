<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AutoIsolirLimitExceeded
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public int $candidateCount,
        public int $maxPerRun,
        public array $candidateIds
    ) {
    }
}
