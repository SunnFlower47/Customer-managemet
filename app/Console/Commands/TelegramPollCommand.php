<?php

namespace App\Console\Commands;

use App\Services\TelegramCommandService;
use App\Services\TelegramService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Throwable;

class TelegramPollCommand extends Command
{
    protected $signature = 'telegram:poll
        {--once : Run a single polling batch and exit}
        {--max-iterations=0 : Stop automatically after N loop iterations (0 = unlimited)}';

    protected $description = 'Long-poll Telegram Bot API getUpdates for deployments without a public HTTPS webhook';

    protected bool $shouldStop = false;

    public function handle(TelegramService $telegram, TelegramCommandService $commandService): int
    {
        if (!$telegram->isConfigured()) {
            $this->error('TELEGRAM_BOT_TOKEN belum dikonfigurasi.');
            return self::FAILURE;
        }

        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn () => $this->shouldStop = true);
            pcntl_signal(SIGINT, fn () => $this->shouldStop = true);
        }

        $offsetCacheKey = 'telegram:poll:offset';
        $offset = (int) Cache::get($offsetCacheKey, 0);
        $maxIterations = max(0, (int) $this->option('max-iterations'));
        $once = (bool) $this->option('once');
        $sleepOnError = max(1, (int) config('telegram.polling.sleep_on_error', 5));

        $iteration = 0;

        do {
            if ($this->shouldStop) {
                break;
            }

            $iteration++;

            try {
                $response = $telegram->getUpdates($offset);

                if (empty($response['ok'])) {
                    $status = (int) ($response['status'] ?? $response['error_code'] ?? 0);
                    $desc = (string) ($response['description'] ?? $response['error'] ?? 'Unknown Telegram API error');

                    if ($status === 409) {
                        $this->error(
                            "Telegram polling ditolak (HTTP 409 Conflict): webhook masih aktif ({$desc}). "
                            . "Jalankan 'php artisan telegram:doctor --fix-webhook' atau hapus webhook terlebih dahulu."
                        );
                    } else {
                        $this->warn("Telegram getUpdates gagal (status={$status}): {$desc}");
                    }

                    if (!$once) {
                        Sleep::sleep($sleepOnError);
                    }
                } elseif (is_array($response['result'] ?? null)) {
                    foreach ($response['result'] as $update) {
                        $updateId = (int) ($update['update_id'] ?? 0);
                        if ($updateId > 0 && $updateId < $offset) {
                            continue;
                        }

                        $chatId = (string) (
                            data_get($update, 'message.chat.id')
                            ?? data_get($update, 'callback_query.message.chat.id')
                            ?? data_get($update, 'callback_query.from.id')
                            ?? '-'
                        );
                        $cmdSummary = TelegramCommandService::extractCommandName($update) ?? 'non-command';

                        $commandService->handleUpdate($update);

                        $this->line("[update #{$updateId}] chat={$chatId} cmd={$cmdSummary} -> diproses");

                        if ($updateId >= $offset) {
                            $offset = $updateId + 1;
                            Cache::forever($offsetCacheKey, $offset);
                        }
                    }
                }
            } catch (Throwable $e) {
                $this->warn('Telegram polling error: ' . $e->getMessage());
                if (!$once) {
                    Sleep::sleep($sleepOnError);
                }
            }

            if ($once || ($maxIterations > 0 && $iteration >= $maxIterations)) {
                break;
            }
        } while (!$this->shouldStop);

        return self::SUCCESS;
    }
}
