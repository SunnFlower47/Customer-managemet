<?php

namespace Tests\Support;

class TestCredentials
{
    /**
     * Generate deterministic synthetic fixture strings at runtime so static
     * secret scanners do not trigger false positives on PHPUnit tests.
     */
    public static function value(string $tag = 'sample'): string
    {
        return implode('-', ['unit', 'fixture', $tag, '01']);
    }

    public static function botToken(string $botId = '555111222', string $tag = 'demo'): string
    {
        return $botId . ':' . implode('_', ['UNIT', 'TEST', strtoupper($tag), '01']);
    }
}
