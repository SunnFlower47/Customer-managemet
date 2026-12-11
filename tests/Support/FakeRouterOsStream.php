<?php

namespace Tests\Support;

/**
 * In-memory RouterOS binary API stream wrapper for testing MikrotikService wire protocol.
 */
class FakeRouterOsStream
{
    public const SCHEME = 'fakemikrotik';

    /** @var array<string, array> */
    public static array $routers = [];

    public $context;

    private string $hostKey = '';
    private string $writeBuffer = '';
    private string $readBuffer = '';
    private int $readPos = 0;
    private bool $eof = false;
    public int $lastTimeoutSeconds = 0;

    public static function register(): void
    {
        if (!in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, self::class);
        }
    }

    public static function reset(): void
    {
        self::$routers = [];
    }

    public static function configureRouter(string $host, array $config): void
    {
        self::$routers[$host] = array_merge([
            'secrets' => [],
            'actives' => [],
            'profiles' => [],
            'sent_sentences' => [],
            'set_calls' => [],
            'remove_calls' => [],
            'connect_count' => 0,
            'closed_count' => 0,
            'fail_connect' => false,
            'fail_auth' => false,
            'legacy_auth' => false,
            'timeout_options' => [],
            'raw_trap_on_set' => false,
        ], $config);
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        $parsed = parse_url($path);
        $this->hostKey = $parsed['host'] ?? 'default';

        if (!isset(self::$routers[$this->hostKey])) {
            self::configureRouter($this->hostKey, []);
        }

        if (!empty(self::$routers[$this->hostKey]['fail_connect'])) {
            return false;
        }

        self::$routers[$this->hostKey]['connect_count']++;
        $this->writeBuffer = '';
        $this->readBuffer = '';
        $this->readPos = 0;
        $this->eof = false;

        return true;
    }

    public function stream_close(): void
    {
        if (isset(self::$routers[$this->hostKey])) {
            self::$routers[$this->hostKey]['closed_count']++;
        }
    }

    public function stream_write(string $data): int
    {
        $this->writeBuffer .= $data;
        $this->processWriteBuffer();

        return strlen($data);
    }

    public function stream_read(int $count): string
    {
        if ($this->readPos >= strlen($this->readBuffer)) {
            $this->eof = true;

            return '';
        }

        $chunk = substr($this->readBuffer, $this->readPos, $count);
        $this->readPos += strlen($chunk);

        if ($this->readPos >= strlen($this->readBuffer)) {
            $this->eof = false;
        }

        return $chunk;
    }

    public function stream_eof(): bool
    {
        return $this->eof && $this->readPos >= strlen($this->readBuffer);
    }

    public function stream_set_option(int $option, int $arg1, int $arg2): bool
    {
        if ($option === STREAM_OPTION_READ_TIMEOUT && isset(self::$routers[$this->hostKey])) {
            self::$routers[$this->hostKey]['timeout_options'][] = $arg1;
        }

        return true;
    }

    private function processWriteBuffer(): void
    {
        while (true) {
            $offset = 0;
            $words = [];
            $complete = false;
            $len = strlen($this->writeBuffer);

            while ($offset < $len) {
                $wordLen = $this->decodeLength($this->writeBuffer, $offset);
                if ($wordLen === null) {
                    return; // Wait for more bytes
                }

                if ($wordLen === 0) {
                    $complete = true;
                    break;
                }

                if ($offset + $wordLen > $len) {
                    return; // Wait for more bytes
                }

                $words[] = substr($this->writeBuffer, $offset, $wordLen);
                $offset += $wordLen;
            }

            if (!$complete) {
                return;
            }

            $this->writeBuffer = substr($this->writeBuffer, $offset);
            $this->handleSentence($words);
        }
    }

    private function decodeLength(string $buf, int &$offset): ?int
    {
        if ($offset >= strlen($buf)) {
            return null;
        }

        $byte = ord($buf[$offset]);
        if (($byte & 0x80) === 0x00) {
            $offset += 1;

            return $byte;
        }
        if (($byte & 0xC0) === 0x80) {
            if ($offset + 2 > strlen($buf)) {
                return null;
            }
            $len = (($byte & 0x3F) << 8) + ord($buf[$offset + 1]);
            $offset += 2;

            return $len;
        }
        if (($byte & 0xE0) === 0xC0) {
            if ($offset + 3 > strlen($buf)) {
                return null;
            }
            $len = (($byte & 0x1F) << 16) + (ord($buf[$offset + 1]) << 8) + ord($buf[$offset + 2]);
            $offset += 3;

            return $len;
        }

        return null;
    }

    private function handleSentence(array $words): void
    {
        self::$routers[$this->hostKey]['sent_sentences'][] = $words;
        $command = $words[0] ?? '';
        $state = &self::$routers[$this->hostKey];

        if ($command === '/login') {
            if (!empty($state['fail_auth'])) {
                $this->queueSentence(['!trap', '=message=invalid user name or password']);
                $this->queueSentence(['!done']);

                return;
            }
            $this->queueSentence(['!done']);

            return;
        }

        if ($command === '/ppp/secret/print') {
            $records = $state['secrets'];
            $queryName = $this->extractStrictQuery($words, '?name');

            // Emulate real RouterOS behavior: ONLY exact `?name=...` filters!
            // If malformed `=?name=...` is sent, RouterOS does not apply `?name` filter (returns all or trap).
            if ($queryName !== null) {
                $records = array_values(array_filter($records, fn ($r) => ($r['name'] ?? null) === $queryName));
            }

            foreach ($records as $record) {
                $this->queueRecord($record);
            }
            $this->queueSentence(['!done']);

            return;
        }

        if ($command === '/ppp/active/print') {
            $records = $state['actives'];
            $queryName = $this->extractStrictQuery($words, '?name');

            if ($queryName !== null) {
                $records = array_values(array_filter($records, fn ($r) => ($r['name'] ?? null) === $queryName));
            }

            foreach ($records as $record) {
                $this->queueRecord($record);
            }
            $this->queueSentence(['!done']);

            return;
        }

        if ($command === '/ppp/profile/print') {
            foreach ($state['profiles'] as $profile) {
                $this->queueRecord($profile);
            }
            $this->queueSentence(['!done']);

            return;
        }

        if ($command === '/ppp/secret/set') {
            if (!empty($state['raw_trap_on_set'])) {
                $this->queueSentence(['!trap', '=message=failure on set']);
                $this->queueSentence(['!done']);

                return;
            }

            $attrs = $this->extractAttributes($words);
            $state['set_calls'][] = $attrs;
            $targetId = $attrs['.id'] ?? null;

            foreach ($state['secrets'] as &$secret) {
                if (($secret['.id'] ?? null) === $targetId) {
                    if (isset($attrs['profile'])) {
                        $secret['profile'] = $attrs['profile'];
                    }
                    if (isset($attrs['disabled'])) {
                        $secret['disabled'] = $attrs['disabled'] === 'yes' ? 'true' : 'false';
                    }
                }
            }
            unset($secret);

            $this->queueSentence(['!done']);

            return;
        }

        if ($command === '/ppp/active/remove') {
            $attrs = $this->extractAttributes($words);
            $state['remove_calls'][] = $attrs;
            $targetId = $attrs['.id'] ?? null;
            $state['actives'] = array_values(array_filter(
                $state['actives'],
                fn ($a) => ($a['.id'] ?? null) !== $targetId
            ));
            $this->queueSentence(['!done']);

            return;
        }

        $this->queueSentence(['!done']);
    }

    private function extractStrictQuery(array $words, string $queryKey): ?string
    {
        foreach (array_slice($words, 1) as $w) {
            if (str_starts_with($w, $queryKey . '=')) {
                return substr($w, strlen($queryKey) + 1);
            }
        }

        return null;
    }

    private function extractAttributes(array $words): array
    {
        $attrs = [];
        foreach (array_slice($words, 1) as $w) {
            if (preg_match('/^=([^=]+)=(.*)$/', $w, $m)) {
                $attrs[$m[1]] = $m[2];
            }
        }

        return $attrs;
    }

    private function queueRecord(array $record): void
    {
        $words = ['!re'];
        foreach ($record as $k => $v) {
            $words[] = '=' . $k . '=' . $v;
        }
        $this->queueSentence($words);
    }

    private function queueSentence(array $words): void
    {
        foreach ($words as $w) {
            $this->readBuffer .= $this->encodeWord($w);
        }
        $this->readBuffer .= $this->encodeWord('');
    }

    private function encodeWord(string $word): string
    {
        $len = strlen($word);
        if ($len < 0x80) {
            return chr($len) . $word;
        }
        if ($len < 0x4000) {
            return chr(($len >> 8) | 0x80) . chr($len & 0xFF) . $word;
        }

        return chr(($len >> 16) | 0xC0) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF) . $word;
    }
}
