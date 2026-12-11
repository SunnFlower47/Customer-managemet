<?php

namespace App\Contracts\Olt;

use App\Models\Olt;

interface TelnetClientInterface
{
    public function execute(Olt $olt, string $command, array $options = []): string;

    /**
     * @param list<string> $commands
     * @return array<string, string>
     */
    public function executeBatch(Olt $olt, array $commands, array $options = []): array;
}
