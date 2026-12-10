<?php

namespace Tests\Feature;

use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\User;
use App\Services\TelegramLinkService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class TelegramFoundationAndWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_telegram_service_logs_when_token_empty_without_http_calls(): void
    {
        config(['telegram.bot_token' => '']);
        Http::fake();
        Log::spy();

        $service = app(TelegramService::class);
        $result = $service->sendMessage('123456', 'Halo admin');

        $this->assertTrue($result['skipped']);
        $this->assertSame('empty_token', $result['reason']);
        Http::assertNothingSent();
        Log::shouldHaveReceived('info')->once();
    }

    public function test_telegram_service_splits_over_4096_chars_and_handles_429_retry_after(): void
    {
        config([
            'telegram.bot_token' => 'secret-bot-token',
            'telegram.retries' => 2,
        ]);

        Sleep::fake();

        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;
            if ($attempts === 1) {
                return Http::response([
                    'ok' => false,
                    'parameters' => ['retry_after' => 2],
                ], 429);
            }

            return Http::response(['ok' => true, 'result' => ['message_id' => $attempts]], 200);
        });

        $longText = str_repeat("Baris informasi pelanggan 12345\n", 180); // > 4096 chars
        $this->assertGreaterThan(4096, mb_strlen($longText));

        $result = app(TelegramService::class)->sendMessage('999001', $longText);

        $this->assertTrue($result['ok']);
        // 1 failed 429 + 1 retry for chunk 1 + 1 call for chunk 2 = 3 HTTP requests
        $this->assertSame(3, $attempts);

        Http::assertSent(function ($request) {
            $data = $request->data();
            return mb_strlen($data['text'], 'UTF-8') <= 4096;
        });

        Sleep::assertSleptTimes(1);
    }

    public function test_webhook_rejects_missing_or_invalid_secret_and_ignores_unlinked_chat(): void
    {
        config([
            'telegram.webhook_secret' => 'super-webhook-secret-xyz',
            'telegram.bot_token' => 'bot-token',
        ]);

        Queue::fake();

        // Missing header
        $this->postJson('/api/telegram/webhook', [
            'message' => ['chat' => ['id' => 111, 'type' => 'private'], 'text' => '/status'],
        ])->assertStatus(401);

        // Wrong header
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'wrong-secret')
            ->postJson('/api/telegram/webhook', [
                'message' => ['chat' => ['id' => 111, 'type' => 'private'], 'text' => '/status'],
            ])->assertStatus(401);

        // Valid secret, unlinked chat, non-/link command -> 200 ignored, no job queued
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'super-webhook-secret-xyz')
            ->postJson('/api/telegram/webhook', [
                'message' => ['chat' => ['id' => 111, 'type' => 'private'], 'text' => '/status'],
            ])
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'ignored' => true]);

        Queue::assertNothingPushed();
    }

    public function test_webhook_accepts_valid_secret_for_linked_user_and_private_link_command(): void
    {
        config([
            'telegram.webhook_secret' => 'super-webhook-secret-xyz',
            'telegram.bot_token' => 'bot-token',
        ]);

        Queue::fake();

        $user = User::factory()->create(['aktif' => true]);
        $user->telegram_chat_id = '555001';
        $user->save();

        // Linked user message -> dispatches ProcessTelegramUpdateJob
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'super-webhook-secret-xyz')
            ->postJson('/api/telegram/webhook', [
                'message' => ['chat' => ['id' => 555001, 'type' => 'private'], 'text' => '/status'],
            ])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        // Unlinked private /link command -> dispatches ProcessTelegramUpdateJob
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'super-webhook-secret-xyz')
            ->postJson('/api/telegram/webhook', [
                'message' => ['chat' => ['id' => 777001, 'type' => 'private'], 'text' => '/link ABC12345'],
            ])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        Queue::assertPushed(ProcessTelegramUpdateJob::class, 2);
    }

    public function test_account_linking_is_private_chat_only_one_time_and_expires_after_10_minutes(): void
    {
        config([
            'telegram.bot_token' => 'bot-token',
            'telegram.webhook_secret' => 'secret-123',
            'telegram.link_token_ttl_minutes' => 10,
        ]);

        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $user = User::factory()->create(['role' => 'admin', 'aktif' => true]);

        $this->actingAs($user)
            ->post('/telegram/link-code')
            ->assertSessionHas('telegram_link_code');

        $code = session('telegram_link_code');

        // 1) Group chat attempt must NOT link
        app(\App\Services\TelegramCommandService::class)->handleUpdate([
            'message' => [
                'chat' => ['id' => -100999, 'type' => 'group'],
                'text' => "/link {$code}",
            ],
        ]);
        $this->assertNull($user->fresh()->telegram_chat_id);

        // 2) Expired code (>10 mins) must fail
        $linkService = app(TelegramLinkService::class);
        $this->travel(11)->minutes();
        $expiredResult = $linkService->redeemCode($code, '888111');
        $this->assertFalse($expiredResult['success']);

        // 3) Fresh code in private chat succeeds and cannot be reused
        $fresh = $linkService->generateCode($user);
        app(\App\Services\TelegramCommandService::class)->handleUpdate([
            'message' => [
                'chat' => ['id' => 888111, 'type' => 'private'],
                'text' => "/link {$fresh['code']}",
            ],
        ]);

        $this->assertSame('888111', $user->fresh()->telegram_chat_id);

        // Reuse same code for another user fails
        $second = $linkService->redeemCode($fresh['code'], '888222');
        $this->assertFalse($second['success']);
    }

    public function test_polling_command_processes_updates_once_and_updates_offset(): void
    {
        config(['telegram.bot_token' => 'bot-token']);
        Cache::forget('telegram:poll:offset');

        $user = User::factory()->create(['aktif' => true]);
        $user->telegram_chat_id = '321321';
        $user->save();

        Http::fake([
            '*/getUpdates' => Http::response([
                'ok' => true,
                'result' => [
                    [
                        'update_id' => 42,
                        'message' => [
                            'chat' => ['id' => 321321, 'type' => 'private'],
                            'text' => '/status',
                        ],
                    ],
                ],
            ], 200),
            '*/sendMessage' => Http::response(['ok' => true], 200),
        ]);

        $this->artisan('telegram:poll', ['--once' => true])
            ->assertExitCode(0);

        $this->assertSame(43, Cache::get('telegram:poll:offset'));
        Http::assertSent(fn ($req) => str_contains($req->url(), '/sendMessage'));
    }
}
