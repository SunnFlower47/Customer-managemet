<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

class TelegramService
{
    public function isConfigured(): bool
    {
        return trim((string) config('telegram.bot_token', '')) !== '';
    }

    public function getMe(): array
    {
        return $this->request('getMe');
    }

    public function getWebhookInfo(): array
    {
        return $this->request('getWebhookInfo');
    }

    public function setWebhook(string $url, ?string $secretToken = null): array
    {
        $payload = [
            'url' => $url,
            'allowed_updates' => ['message', 'callback_query'],
        ];

        if ($secretToken !== null && $secretToken !== '') {
            $payload['secret_token'] = $secretToken;
        }

        return $this->request('setWebhook', $payload);
    }

    public function deleteWebhook(bool $dropPendingUpdates = false): array
    {
        return $this->request('deleteWebhook', [
            'drop_pending_updates' => $dropPendingUpdates,
        ]);
    }

    /**
     * Register bot command menu via Telegram Bot API setMyCommands.
     *
     * @param list<array{command: string, description: string}> $commands
     */
    public function setMyCommands(array $commands, ?array $scope = null): array
    {
        $payload = [
            'commands' => array_values($commands),
        ];

        if ($scope !== null) {
            $payload['scope'] = $scope;
        }

        return $this->request('setMyCommands', $payload);
    }

    /**
     * Send a message to a Telegram chat, splitting payloads larger than 4096 characters.
     */
    public function sendMessage(string|int $chatId, string $text, array $options = []): array
    {
        $maxLength = (int) config('telegram.max_message_length', 4096);
        $chunks = $this->splitMessage($text, $maxLength);
        $lastResult = ['ok' => true, 'chunks' => count($chunks)];

        foreach ($chunks as $index => $chunk) {
            $isLast = $index === array_key_last($chunks);
            $payload = [
                'chat_id' => (string) $chatId,
                'text' => $chunk,
                'parse_mode' => $options['parse_mode'] ?? 'HTML',
                'disable_web_page_preview' => $options['disable_web_page_preview'] ?? true,
            ];

            if ($isLast && isset($options['reply_markup'])) {
                $payload['reply_markup'] = $options['reply_markup'];
            }

            if ($index === 0 && isset($options['reply_to_message_id'])) {
                $payload['reply_to_message_id'] = $options['reply_to_message_id'];
            }

            $lastResult = $this->request('sendMessage', $payload);
        }

        return $lastResult;
    }

    public function answerCallbackQuery(string $callbackQueryId, ?string $text = null, bool $showAlert = false): array
    {
        $payload = [
            'callback_query_id' => $callbackQueryId,
            'show_alert' => $showAlert,
        ];

        if ($text !== null && $text !== '') {
            $payload['text'] = mb_substr($text, 0, 200);
        }

        return $this->request('answerCallbackQuery', $payload);
    }

    public function editMessageText(string|int $chatId, int $messageId, string $text, array $options = []): array
    {
        $payload = [
            'chat_id' => (string) $chatId,
            'message_id' => $messageId,
            'text' => mb_substr($text, 0, (int) config('telegram.max_message_length', 4096)),
            'parse_mode' => $options['parse_mode'] ?? 'HTML',
            'disable_web_page_preview' => $options['disable_web_page_preview'] ?? true,
        ];

        if (array_key_exists('reply_markup', $options)) {
            $payload['reply_markup'] = $options['reply_markup'];
        }

        return $this->request('editMessageText', $payload);
    }

    public function getUpdates(int $offset = 0, ?int $pollTimeout = null): array
    {
        $longPoll = $pollTimeout ?? (int) config('telegram.polling.timeout', 25);
        $httpTimeout = max((int) config('telegram.timeout', 10), $longPoll + 5);

        return $this->request('getUpdates', [
            'offset' => $offset,
            'timeout' => $longPoll,
            'allowed_updates' => ['message', 'callback_query'],
        ], $httpTimeout);
    }

    /**
     * Split long text into <= $maxLength chunks at newline boundaries when possible.
     *
     * @return list<string>
     */
    public function splitMessage(string $text, int $maxLength = 4096): array
    {
        $maxLength = max(1, min($maxLength, 4096));

        if (mb_strlen($text, 'UTF-8') <= $maxLength) {
            return [$text];
        }

        $chunks = [];
        $current = '';

        foreach (explode("\n", $text) as $line) {
            $candidate = $current === '' ? $line : ($current . "\n" . $line);

            if (mb_strlen($candidate, 'UTF-8') <= $maxLength) {
                $current = $candidate;
                continue;
            }

            if ($current !== '') {
                $chunks[] = $current;
                $current = '';
            }

            // Hard-wrap single line exceeding maxLength
            while (mb_strlen($line, 'UTF-8') > $maxLength) {
                $chunks[] = mb_substr($line, 0, $maxLength, 'UTF-8');
                $line = mb_substr($line, $maxLength, null, 'UTF-8');
            }

            $current = $line;
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks ?: [''];
    }

    public function escape(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    protected function request(string $method, array $payload = [], ?int $timeoutOverride = null): array
    {
        $token = trim((string) config('telegram.bot_token', ''));

        if ($token === '') {
            Log::info('[Telegram] BOT TOKEN kosong, pesan/request dicatat ke log saja.', [
                'method' => $method,
                'chat_id' => $payload['chat_id'] ?? null,
                'preview' => isset($payload['text']) ? mb_substr(strip_tags((string) $payload['text']), 0, 300) : null,
            ]);

            return [
                'ok' => false,
                'skipped' => true,
                'reason' => 'empty_token',
            ];
        }

        $baseUrl = rtrim((string) config('telegram.api_base_url', 'https://api.telegram.org'), '/');
        $url = "{$baseUrl}/bot{$token}/{$method}";
        $timeout = $timeoutOverride ?? (int) config('telegram.timeout', 10);
        $maxRetries = max(0, (int) config('telegram.retries', 2));

        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $response = Http::timeout($timeout)->asJson()->post($url, $payload);
                $status = $response->status();
                $json = $response->json();
                $errorCode = data_get($json, 'error_code');

                Log::debug('[Telegram] Hasil request API.', [
                    'method' => $method,
                    'status' => $status,
                    'ok' => $response->successful() && (bool) data_get($json, 'ok', true),
                    'error_code' => $errorCode,
                    'chat_id' => $payload['chat_id'] ?? null,
                ]);

                if ($response->successful()) {
                    return is_array($json) ? $json : ['ok' => true];
                }

                if ($status === 429 && $attempt <= $maxRetries) {
                    $retryAfter = (int) data_get($json, 'parameters.retry_after', 1);
                    $waitSeconds = min(max($retryAfter, 1), 15);
                    Log::warning('[Telegram] Rate limited (429), menunggu retry_after.', [
                        'method' => $method,
                        'attempt' => $attempt,
                        'retry_after' => $waitSeconds,
                    ]);
                    Sleep::sleep($waitSeconds);
                    continue;
                }

                if ($status >= 500 && $attempt <= $maxRetries) {
                    Sleep::sleep(1);
                    continue;
                }

                Log::warning('[Telegram] API mengembalikan error.', [
                    'method' => $method,
                    'status' => $status,
                    'error_code' => $errorCode,
                    'description' => $this->redactToken((string) data_get($json, 'description', ''), $token),
                ]);

                return [
                    'ok' => false,
                    'status' => $status,
                    'error_code' => $errorCode,
                    'description' => $this->redactToken((string) data_get($json, 'description', 'Telegram API error'), $token),
                ];
            } catch (ConnectionException $e) {
                if ($attempt <= $maxRetries) {
                    Sleep::sleep(1);
                    continue;
                }

                Log::error('[Telegram] Koneksi gagal.', [
                    'method' => $method,
                    'error' => $this->redactToken($e->getMessage(), $token),
                ]);

                return ['ok' => false, 'error' => 'connection_failed'];
            } catch (Throwable $e) {
                Log::error('[Telegram] Error tidak terduga.', [
                    'method' => $method,
                    'error' => $this->redactToken($e->getMessage(), $token),
                ]);

                return ['ok' => false, 'error' => 'unexpected_error'];
            }
        }
    }

    protected function redactToken(string $message, string $token): string
    {
        $redacted = $message;

        if ($token !== '') {
            $redacted = str_replace([$token, rawurlencode($token)], '[REDACTED]', $redacted);
        }

        return (string) preg_replace('/\bbot\d+:[A-Za-z0-9_-]{8,}/', 'bot[REDACTED]', $redacted);
    }
}
