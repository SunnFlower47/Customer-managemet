<?php

namespace App\ValueObjects\Olt;

class PonLocation
{
    public function __construct(
        public readonly int $frame = 1,
        public readonly int $slot = 1,
        public readonly int $port = 1,
        public readonly ?int $onuId = null,
        public readonly ?string $rawName = null
    ) {
    }

    public static function fromCardPort(int $card, int $port, ?int $onuId = null, int $frame = 1, ?string $rawName = null): self
    {
        return new self(
            frame: $frame,
            slot: $card,
            port: $port,
            onuId: $onuId,
            rawName: $rawName
        );
    }

    public static function parse(string $raw, int $defaultFrame = 1): self
    {
        $trimmed = trim($raw);

        // Pattern: prefix 1/2/3:4 or 1/2/3 or 2/3
        if (preg_match('/(\d+)\/(\d+)\/(\d+)(?::(\d+))?/', $trimmed, $m)) {
            return new self(
                frame: (int) $m[1],
                slot: (int) $m[2],
                port: (int) $m[3],
                onuId: isset($m[4]) ? (int) $m[4] : null,
                rawName: $trimmed
            );
        }

        if (preg_match('/(\d+)\/(\d+)(?::(\d+))?/', $trimmed, $m)) {
            return new self(
                frame: $defaultFrame,
                slot: (int) $m[1],
                port: (int) $m[2],
                onuId: isset($m[3]) ? (int) $m[3] : null,
                rawName: $trimmed
            );
        }

        return new self(frame: $defaultFrame, slot: 1, port: 1, rawName: $trimmed ?: null);
    }

    public function formatPort(?string $template = null): string
    {
        $tpl = $template ?: 'pon-{frame}/{slot}/{port}';

        return strtr($tpl, [
            '{frame}' => (string) $this->frame,
            '{slot}' => (string) $this->slot,
            '{card}' => (string) $this->slot,
            '{port}' => (string) $this->port,
        ]);
    }

    public function formatOnu(?string $template = null): string
    {
        $tpl = $template ?: 'pon-{frame}/{slot}/{port}:{onu_id}';

        return strtr($tpl, [
            '{frame}' => (string) $this->frame,
            '{slot}' => (string) $this->slot,
            '{card}' => (string) $this->slot,
            '{port}' => (string) $this->port,
            '{onu_id}' => (string) ($this->onuId ?? 0),
        ]);
    }

    public function shortIdentifier(): string
    {
        return $this->onuId !== null
            ? "{$this->slot}/{$this->port}:{$this->onuId}"
            : "{$this->slot}/{$this->port}";
    }
}
