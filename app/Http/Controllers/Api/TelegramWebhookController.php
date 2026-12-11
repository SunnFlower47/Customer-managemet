<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\User;
use App\Services\TelegramCommandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TelegramWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $expectedSecret = (string) config('telegram.webhook_secret', '');
        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($expectedSecret === '' || $providedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $payload = $request->all();
        if (!is_array($payload) || (empty($payload['message']) && empty($payload['callback_query']))) {
            return response()->json(['ok' => true, 'ignored' => true], 200);
        }

        $chatId = (string) (
            data_get($payload, 'message.chat.id')
            ?? data_get($payload, 'callback_query.message.chat.id')
            ?? data_get($payload, 'callback_query.from.id')
            ?? ''
        );

        if ($chatId === '') {
            return response()->json(['ok' => true, 'ignored' => true], 200);
        }

        Log::debug('[Telegram] Webhook update masuk.', [
            'update_id' => $payload['update_id'] ?? null,
            'chat_id' => $chatId,
            'command' => TelegramCommandService::extractCommandName($payload),
        ]);

        $isCommand = TelegramCommandService::isCommandMessage($payload);
        if (!$isCommand) {
            $linked = User::where('telegram_chat_id', $chatId)
                ->where('aktif', true)
                ->exists();

            if (!$linked) {
                return response()->json(['ok' => true, 'ignored' => true], 200);
            }
        }

        ProcessTelegramUpdateJob::dispatch($payload);

        return response()->json(['ok' => true], 200);
    }
}
