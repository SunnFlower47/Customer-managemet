<?php

namespace App\Contracts\Olt;

use App\Models\Olt;

interface SshClientInterface
{
    public function execute(Olt $olt, string $command, array $options = []): string;
}
