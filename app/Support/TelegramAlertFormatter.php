<?php

namespace App\Support;

use Illuminate\Support\Collection;

class TelegramAlertFormatter
{
    public static function format(
        string $title,
        string $location,
        Collection|array $affectedCustomers = [],
        ?int $totalAffected = null,
        ?string $detailUrl = null,
        ?string $notes = null
    ): string {
        $customers = collect($affectedCustomers)->filter()->values();
        $count = $totalAffected ?? $customers->count();
        $time = now()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB';

        $lines = [
            '<b>' . self::escape($title) . '</b>',
            '<b>Lokasi:</b> ' . self::escape($location),
            '<b>Terdampak:</b> ' . $count . ' pelanggan',
        ];

        if ($customers->isNotEmpty()) {
            $preview = $customers->take(10)->map(fn ($name) => '• ' . self::escape((string) $name));
            $lines[] = "<b>Daftar Pelanggan (maks 10):</b>\n" . $preview->implode("\n");

            if ($count > 10) {
                $lines[] = '<i>...dan ' . ($count - 10) . ' pelanggan lainnya</i>';
            }
        }

        if ($notes !== null && trim($notes) !== '') {
            $lines[] = '<b>Detail:</b> ' . self::escape($notes);
        }

        $lines[] = '<b>Waktu:</b> ' . self::escape($time);

        if ($detailUrl !== null && trim($detailUrl) !== '') {
            $safeUrl = self::escape($detailUrl);
            $lines[] = "<a href=\"{$safeUrl}\">Buka Halaman Detail</a>";
        }

        return implode("\n", $lines);
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
