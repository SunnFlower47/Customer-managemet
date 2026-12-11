<?php

namespace App\DataTransferObjects\Olt;

class DriverResult
{
    public const STATUS_OK = 'ok';
    public const STATUS_UNSUPPORTED = 'unsupported';
    public const STATUS_ERROR = 'error';

    public function __construct(
        public readonly bool $success,
        public readonly mixed $data = null,
        public readonly string $message = '',
        public readonly string $status = self::STATUS_OK,
        public readonly array $meta = []
    ) {
    }

    public static function ok(mixed $data = null, string $message = 'OK', array $meta = []): self
    {
        return new self(
            success: true,
            data: $data,
            message: $message,
            status: self::STATUS_OK,
            meta: $meta
        );
    }

    public static function unsupported(string $feature, ?string $message = null, array $meta = []): self
    {
        return new self(
            success: false,
            data: null,
            message: $message ?? "Fitur {$feature} tidak didukung perangkat ini",
            status: self::STATUS_UNSUPPORTED,
            meta: array_merge(['unsupported_feature' => $feature], $meta)
        );
    }

    public static function failure(string $message, array $meta = []): self
    {
        return new self(
            success: false,
            data: null,
            message: $message,
            status: self::STATUS_ERROR,
            meta: $meta
        );
    }

    public function isUnsupported(): bool
    {
        return $this->status === self::STATUS_UNSUPPORTED;
    }

    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'status' => $this->status,
            'message' => $this->message,
            'data' => $this->data,
            'meta' => $this->meta,
        ];
    }
}
