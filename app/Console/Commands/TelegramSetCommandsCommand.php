<?php

namespace App\Console\Commands;

use App\Services\TelegramService;
use Illuminate\Console\Command;

class TelegramSetCommandsCommand extends Command
{
    protected $signature = 'telegram:set-commands';

    protected $description = 'Register the bot slash-command menu via Telegram Bot API setMyCommands';

    /**
     * @return list<array{command: string, description: string}>
     */
    public static function commandDefinitions(): array
    {
        return [
            ['command' => 'start', 'description' => 'Mulai bot & panduan awal'],
            ['command' => 'help', 'description' => 'Daftar perintah sesuai hak akses'],
            ['command' => 'link', 'description' => 'Tautkan akun admin via kode (private chat)'],
            ['command' => 'status', 'description' => 'Ringkasan router, OLT, ONU offline, & isolir'],
            ['command' => 'cek', 'description' => 'Cari info pelanggan (PPPoE atau nama)'],
            ['command' => 'onu', 'description' => 'Info ONU & RX power (read-only)'],
            ['command' => 'tagihan', 'description' => 'Cek tunggakan & 3 pembayaran terakhir'],
            ['command' => 'isolir', 'description' => 'Isolir 1 pelanggan (2 langkah konfirmasi)'],
            ['command' => 'unisolir', 'description' => 'Buka isolir 1 pelanggan (2 langkah konfirmasi)'],
        ];
    }

    public function handle(TelegramService $telegram): int
    {
        if (!$telegram->isConfigured()) {
            $this->error('TELEGRAM_BOT_TOKEN belum dikonfigurasi di .env.');
            return self::FAILURE;
        }

        $commands = self::commandDefinitions();
        $result = $telegram->setMyCommands($commands);

        if (!empty($result['ok'])) {
            $this->info('Menu perintah Telegram berhasil didaftarkan (' . count($commands) . ' perintah):');
            foreach ($commands as $item) {
                $this->line("  /{$item['command']} — {$item['description']}");
            }

            return self::SUCCESS;
        }

        $status = (string) ($result['status'] ?? $result['error_code'] ?? 'unknown');
        $desc = (string) ($result['description'] ?? $result['error'] ?? 'Unknown Telegram API error');
        $this->error("Gagal mendaftarkan perintah ke Telegram (status={$status}): {$desc}");

        return self::FAILURE;
    }
}
