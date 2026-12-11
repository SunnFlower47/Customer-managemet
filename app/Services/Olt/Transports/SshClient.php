<?php

namespace App\Services\Olt\Transports;

use App\Contracts\Olt\SshClientInterface;
use App\Exceptions\Olt\UnsupportedOperationException;
use App\Models\Olt;

class SshClient implements SshClientInterface
{
    public function execute(Olt $olt, string $command, array $options = []): string
    {
        throw new UnsupportedOperationException(
            'Transport SSH belum diaktifkan. Direkomendasikan memasang phpseclib/phpseclib (lisensi MIT) '
            . 'jika perangkat OLT hanya menyediakan SSH, atau gunakan SNMP/Telnet.'
        );
    }
}
