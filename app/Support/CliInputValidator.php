<?php

namespace App\Support;

use InvalidArgumentException;

class CliInputValidator
{
    public const SERIAL_REGEX = '/^[A-Za-z0-9_-]{1,64}$/';
    public const ONT_TYPE_REGEX = '/^[A-Za-z0-9._-]{1,64}$/';
    public const PPPOE_USERNAME_REGEX = '/^[A-Za-z0-9._@-]{1,128}$/';
    public const PPPOE_PASSWORD_REGEX = '/^[\x21-\x7E]{1,128}$/';
    public const PROFILE_TOKEN_REGEX = '/^[A-Za-z0-9._-]{1,64}$/';
    public const IPV4_REGEX = '/^(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)$/';

    public static function assertSafe(string $value, string $field, string $pattern): string
    {
        if (preg_match('/[\x00-\x1F\x7F\r\n]/', $value)) {
            throw new InvalidArgumentException("Input '{$field}' mengandung karakter kontrol atau newline yang tidak diizinkan.");
        }

        if (!preg_match($pattern, $value)) {
            throw new InvalidArgumentException("Format input '{$field}' tidak valid untuk perintah CLI OLT.");
        }

        return $value;
    }

    public static function assertSerial(string $serial, string $field = 'serial_number'): string
    {
        return self::assertSafe($serial, $field, self::SERIAL_REGEX);
    }

    public static function assertPositiveInt(mixed $value, string $field): int
    {
        if (!is_numeric($value) || (int) $value < 1) {
            throw new InvalidArgumentException("Input '{$field}' harus berupa bilangan bulat positif.");
        }

        return (int) $value;
    }
}
