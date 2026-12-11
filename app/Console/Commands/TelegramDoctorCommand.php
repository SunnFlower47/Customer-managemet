<?php

namespace App\Console\Commands;

use App\Services\TelegramService;
use App\Services\TelegramSettingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class TelegramDoctorCommand extends Command
{
    protected $signature = 'telegram:doctor
        {--fix-webhook : Hapus webhook aktif dengan deleteWebhook jika mode polling digunakan}';

    protected $description = 'Diagnose Telegram bot token, connectivity (getMe), webhook state, queue backlog, and local mode pitfalls';

    public function handle(TelegramService $telegram, TelegramSettingService $settings): int
    {
        $token = trim((string) config('telegram.bot_token', ''));
        $tokenConfigured = $token !== '';
        $configMode = (string) config('telegram.mode', 'webhook');
        $effectiveMode = (string) $settings->get('mode', $configMode);
        $appUrl = (string) config('app.url', '');
        $queueConnection = (string) config('queue.default', 'sync');

        $this->info('=== TELEGRAM BOT DOCTOR ===');
        $this->line('TELEGRAM_BOT_TOKEN : ' . ($tokenConfigured ? 'TERISI (panjang ' . strlen($token) . ' karakter)' : 'KOSONG'));
        $this->line("TELEGRAM_MODE (.env): {$configMode}");
        if ($effectiveMode !== $configMode) {
            $this->line("Mode efektif (UI)   : {$effectiveMode}");
        }
        $this->line('APP_URL             : ' . ($appUrl !== '' ? $appUrl : '(kosong)'));
        $this->line("QUEUE_CONNECTION    : {$queueConnection}");

        $this->renderQueueStats();

        if (!$tokenConfigured) {
            $this->error('TELEGRAM_BOT_TOKEN belum diisi pada .env; tidak dapat menghubungi Telegram Bot API (getMe / getWebhookInfo).');
            return self::FAILURE;
        }

        // 1. Check getMe
        $me = $telegram->getMe();
        if (!empty($me['ok']) && is_array($me['result'] ?? null)) {
            $botUsername = (string) ($me['result']['username'] ?? '-');
            $botId = (string) ($me['result']['id'] ?? '-');
            $this->line("getMe               : OK (@{$botUsername}, id: {$botId})");
        } else {
            $errStatus = (string) ($me['status'] ?? $me['error_code'] ?? $me['error'] ?? 'unknown');
            $errDesc = (string) ($me['description'] ?? 'Gagal menghubungi Telegram API');
            $this->error("getMe               : GAGAL (status={$errStatus}, desc={$errDesc})");
        }

        // 2. Check getWebhookInfo
        $webhookInfo = $telegram->getWebhookInfo();
        $webhookUrl = '';
        if (!empty($webhookInfo['ok']) && is_array($webhookInfo['result'] ?? null)) {
            $res = $webhookInfo['result'];
            $webhookUrl = trim((string) ($res['url'] ?? ''));
            $pendingCount = (int) ($res['pending_update_count'] ?? 0);
            $lastError = trim((string) ($res['last_error_message'] ?? ''));

            $this->line('getWebhookInfo.url                  : ' . ($webhookUrl !== '' ? $webhookUrl : '(kosong / tidak aktif)'));
            $this->line("getWebhookInfo.pending_update_count : {$pendingCount}");
            $this->line('getWebhookInfo.last_error_message   : ' . ($lastError !== '' ? $lastError : '(tidak ada)'));
        } else {
            $errStatus = (string) ($webhookInfo['status'] ?? $webhookInfo['error_code'] ?? $webhookInfo['error'] ?? 'unknown');
            $errDesc = (string) ($webhookInfo['description'] ?? 'Gagal mengambil webhook info');
            $this->warn("getWebhookInfo      : GAGAL (status={$errStatus}, desc={$errDesc})");
        }

        // 3. Transport diagnostics & --fix-webhook
        if ($effectiveMode === 'polling' && $webhookUrl !== '') {
            $this->warn(
                "PERINGATAN: TELEGRAM_MODE=polling tetapi webhook masih aktif ({$webhookUrl}). "
                . 'Polling getUpdates akan gagal dengan HTTP 409 Conflict!'
            );

            if ($this->option('fix-webhook')) {
                $deleted = $telegram->deleteWebhook(false);
                if (!empty($deleted['ok'])) {
                    $this->info('Webhook berhasil dihapus via deleteWebhook.');
                } else {
                    $this->error('Gagal menghapus webhook: ' . ($deleted['description'] ?? 'unknown error'));
                }
            } else {
                $this->line('Jalankan: php artisan telegram:doctor --fix-webhook');
            }
        }

        if ($effectiveMode === 'webhook' && !$this->isPublicHttpsUrl($appUrl)) {
            $this->warn(
                "PERINGATAN: TELEGRAM_MODE=webhook tetapi APP_URL ({$appUrl}) bukan HTTPS publik. "
                . 'Telegram tidak dapat mengirim webhook ke localhost/HTTP non-publik. Gunakan TELEGRAM_MODE=polling + php artisan telegram:poll untuk testing lokal.'
            );
        }

        return self::SUCCESS;
    }

    protected function renderQueueStats(): void
    {
        try {
            $pending = Schema::hasTable('jobs') ? DB::table('jobs')->count() : null;
            $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null;

            $pendingText = $pending === null ? 'tabel jobs tidak ada' : (string) $pending;
            $failedText = $failed === null ? 'tabel failed_jobs tidak ada' : (string) $failed;

            $this->line("Queue jobs          : menunggu={$pendingText}, gagal={$failedText}");
        } catch (Throwable $e) {
            $this->warn('Queue jobs          : gagal membaca status tabel queue (' . $e->getMessage() . ')');
        }
    }

    protected function isPublicHttpsUrl(string $url): bool
    {
        if (!str_starts_with(strtolower($url), 'https://')) {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return false;
        }

        if (str_ends_with($host, '.test') || str_ends_with($host, '.local') || str_ends_with($host, '.localhost')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return true;
    }
}
