<?php

namespace App\Services\Olt\Transports;

use App\Contracts\Olt\TelnetClientInterface;
use App\Exceptions\Olt\AuthFailedException;
use App\Exceptions\Olt\ConnectionFailedException;
use App\Exceptions\Olt\TimeoutException;
use App\Models\Olt;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class TelnetClient implements TelnetClientInterface
{
    protected const IAC = 255;
    protected const DONT = 254;
    protected const DO = 253;
    protected const WONT = 252;
    protected const WILL = 251;
    protected const SB = 250;
    protected const SE = 240;

    protected ?Closure $socketOpener;

    public function __construct(?Closure $socketOpener = null)
    {
        $this->socketOpener = $socketOpener;
    }

    public function execute(Olt $olt, string $command, array $options = []): string
    {
        $results = $this->executeBatch($olt, [$command], $options);

        return $results[$command] ?? '';
    }

    public function executeBatch(Olt $olt, array $commands, array $options = []): array
    {
        foreach ($commands as $cmd) {
            $this->assertSafeCommand($cmd);
        }

        $lockKey = 'olt:telnet:' . ($olt->id ?: md5((string) $olt->ip_address . ':' . ($olt->port ?? 23)));
        $lockTtl = max(5, (int) config('olt.transport.telnet.lock_ttl', 30));
        $lockWait = max(0, (int) config('olt.transport.telnet.lock_wait', 5));

        $lock = Cache::lock($lockKey, $lockTtl);
        try {
            $lock->block($lockWait);
        } catch (LockTimeoutException $e) {
            throw new TimeoutException("Timeout menunggu lock sesi Telnet untuk OLT '{$olt->kode_olt}'.", 0, $e);
        }

        $socket = null;

        try {
            $connectTimeout = max(1, (int) ($options['connect_timeout'] ?? config('olt.transport.telnet.connect_timeout', 5)));
            $readTimeout = max(1, (int) ($options['read_timeout'] ?? config('olt.transport.telnet.read_timeout', 5)));
            $port = (int) ($olt->port ?: 23);

            $socket = $this->openSocket((string) $olt->ip_address, $port, $connectTimeout);
            stream_set_timeout($socket, $readTimeout);

            $promptRegex = (string) ($options['prompt_regex'] ?? '/(?:^|[\r\n])[^\r\n]{1,64}[>#\]]\s*$/');
            $this->authenticate($socket, $olt, $promptRegex, $readTimeout);

            if (!empty($options['pagination_command'])) {
                $this->runSingleCommand($socket, (string) $options['pagination_command'], $promptRegex, $readTimeout);
            }

            $outputs = [];
            foreach ($commands as $cmd) {
                $outputs[$cmd] = $this->runSingleCommand($socket, $cmd, $promptRegex, $readTimeout);
            }

            return $outputs;
        } finally {
            if (is_resource($socket)) {
                @fclose($socket);
            }
            $lock->release();
        }
    }

    /**
     * @return resource
     */
    protected function openSocket(string $host, int $port, int $timeout)
    {
        if ($this->socketOpener !== null) {
            $socket = ($this->socketOpener)($host, $port, $timeout);
        } else {
            $errno = 0;
            $errstr = '';
            $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeout);
            if (!$socket) {
                throw new ConnectionFailedException("Koneksi Telnet gagal ke {$host}:{$port}: {$errstr} ({$errno})");
            }
        }

        if (!is_resource($socket)) {
            throw new ConnectionFailedException("Gagal membuka socket Telnet ke {$host}:{$port}.");
        }

        return $socket;
    }

    protected function authenticate($socket, Olt $olt, string $promptRegex, int $timeout): void
    {
        $userPrompt = '/(?:username|login|user)\s*:\s*$/i';
        $passPrompt = '/password\s*:\s*$/i';
        $authFailRegex = '/(?:authentication\s+failed|login\s+incorrect|invalid\s+(?:username|password)|bad\s+password|access\s+denied)/i';

        $username = (string) ($olt->username ?? '');
        $password = (string) ($olt->decrypted_password ?? '');

        $step = $this->readUntilAny($socket, [
            'user' => $userPrompt,
            'pass' => $passPrompt,
            'prompt' => $promptRegex,
            'fail' => $authFailRegex,
        ], $timeout);

        if ($step['matched'] === 'fail') {
            throw new AuthFailedException('Autentikasi Telnet ditolak oleh perangkat.');
        }

        if ($step['matched'] === 'user') {
            $this->writeLine($socket, $username);
            $step = $this->readUntilAny($socket, [
                'pass' => $passPrompt,
                'prompt' => $promptRegex,
                'fail' => $authFailRegex,
            ], $timeout);

            if ($step['matched'] === 'fail') {
                throw new AuthFailedException('Username Telnet ditolak oleh perangkat.');
            }
        }

        if ($step['matched'] === 'pass') {
            $this->writeLine($socket, $password);
            $step = $this->readUntilAny($socket, [
                'prompt' => $promptRegex,
                'fail' => $authFailRegex,
                'pass' => $passPrompt,
            ], $timeout);

            if (in_array($step['matched'], ['fail', 'pass'], true)) {
                throw new AuthFailedException('Password Telnet ditolak oleh perangkat.');
            }
        }

        if ($step['matched'] !== 'prompt') {
            throw new TimeoutException('Prompt CLI tidak muncul setelah login Telnet.');
        }
    }

    protected function runSingleCommand($socket, string $command, string $promptRegex, int $timeout): string
    {
        $this->writeLine($socket, $command);

        $pagerRegex = '/(?:--+\s*More\s*--+|----\s*More\s*----|\bMore\s*:\s*<\s*space\s*>)/i';
        $deadline = microtime(true) + $timeout;
        $buffer = '';

        while (microtime(true) < $deadline) {
            $chunk = $this->readChunkHandlingIac($socket);

            if ($chunk === null) {
                $meta = stream_get_meta_data($socket);
                if (!empty($meta['timed_out'])) {
                    throw new TimeoutException("Telnet read timeout saat menjalankan '{$command}'.");
                }
                if (feof($socket)) {
                    break;
                }
                usleep(10000);
                continue;
            }

            $buffer .= $chunk;
            $clean = $this->stripAnsi($buffer);

            if (preg_match($pagerRegex, $clean)) {
                $buffer = (string) preg_replace($pagerRegex, "\n", $clean);
                fwrite($socket, ' ');
                fflush($socket);
                continue;
            }

            if (preg_match($promptRegex, $clean)) {
                return $this->cleanCommandOutput($clean, $command, $promptRegex);
            }
        }

        throw new TimeoutException("Timeout menunggu prompt selesai untuk perintah Telnet '{$command}'.");
    }

    /**
     * @param array<string, string> $patterns
     * @return array{matched: string, buffer: string}
     */
    protected function readUntilAny($socket, array $patterns, int $timeout): array
    {
        $deadline = microtime(true) + $timeout;
        $buffer = '';

        while (microtime(true) < $deadline) {
            $chunk = $this->readChunkHandlingIac($socket);

            if ($chunk === null) {
                $meta = stream_get_meta_data($socket);
                if (!empty($meta['timed_out'])) {
                    throw new TimeoutException('Telnet read timeout menunggu respons perangkat.');
                }
                if (feof($socket)) {
                    break;
                }
                usleep(10000);
                continue;
            }

            $buffer .= $chunk;
            $clean = $this->stripAnsi($buffer);

            foreach ($patterns as $name => $regex) {
                if (@preg_match($regex, $clean) === 1) {
                    return ['matched' => $name, 'buffer' => $clean];
                }
            }
        }

        throw new TimeoutException('Timeout menunggu respons/prompt dari sesi Telnet.');
    }

    /**
     * Read bytes from socket and process RFC 854 Telnet IAC negotiations transparently.
     */
    protected function readChunkHandlingIac($socket): ?string
    {
        $raw = @fread($socket, 4096);
        if ($raw === false || $raw === '') {
            return null;
        }

        $len = strlen($raw);
        $out = '';
        $i = 0;

        while ($i < $len) {
            $byte = ord($raw[$i]);
            if ($byte !== self::IAC) {
                $out .= $raw[$i];
                $i++;
                continue;
            }

            if ($i + 1 >= $len) {
                break;
            }

            $cmd = ord($raw[$i + 1]);

            if ($cmd === self::IAC) {
                $out .= chr(self::IAC);
                $i += 2;
                continue;
            }

            if (in_array($cmd, [self::DO, self::DONT, self::WILL, self::WONT], true)) {
                if ($i + 2 < $len) {
                    $option = $raw[$i + 2];
                    if ($cmd === self::DO) {
                        @fwrite($socket, chr(self::IAC) . chr(self::WONT) . $option);
                    } elseif ($cmd === self::WILL) {
                        @fwrite($socket, chr(self::IAC) . chr(self::DONT) . $option);
                    }
                    @fflush($socket);
                    $i += 3;
                } else {
                    $i += 2;
                }
                continue;
            }

            if ($cmd === self::SB) {
                $i += 2;
                while ($i < $len) {
                    if (ord($raw[$i]) === self::IAC && ($i + 1 < $len) && ord($raw[$i + 1]) === self::SE) {
                        $i += 2;
                        break;
                    }
                    $i++;
                }
                continue;
            }

            $i += 2;
        }

        return $out;
    }

    protected function writeLine($socket, string $line): void
    {
        if (@fwrite($socket, $line . "\r\n") === false) {
            throw new ConnectionFailedException('Gagal mengirim data ke socket Telnet.');
        }
        @fflush($socket);
    }

    protected function stripAnsi(string $text): string
    {
        $clean = (string) preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $text);

        return str_replace(["\r\n", "\r"], "\n", $clean);
    }

    protected function cleanCommandOutput(string $raw, string $command, string $promptRegex): string
    {
        $clean = (string) preg_replace($promptRegex, '', $raw);
        $lines = explode("\n", trim($clean));

        if (!empty($lines) && str_contains(trim($lines[0]), trim($command))) {
            array_shift($lines);
        }

        return trim(implode("\n", $lines));
    }

    protected function assertSafeCommand(string $command): void
    {
        if (trim($command) === '' || preg_match('/[\r\n\x00]/', $command)) {
            throw new InvalidArgumentException('Perintah Telnet mengandung karakter kontrol yang dilarang.');
        }
    }
}
