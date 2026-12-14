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
use Tests\Support\TestCredentials;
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
            'telegram.bot_token' => TestCredentials::botToken('100001', 'split'),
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
        $whSecret = TestCredentials::value('wh-sec');
        $wrongWhSecret = TestCredentials::value('wh-wrong');
        config([
            'telegram.webhook_secret' => $whSecret,
            'telegram.bot_token' => TestCredentials::botToken('100002', 'wh1'),
        ]);

        Queue::fake();

        // Missing header
        $this->postJson('/api/telegram/webhook', [
            'message' => ['chat' => ['id' => 111, 'type' => 'private'], 'text' => '/status'],
        ])->assertStatus(401);

        // Wrong header
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $wrongWhSecret)
            ->postJson('/api/telegram/webhook', [
                'message' => ['chat' => ['id' => 111, 'type' => 'private'], 'text' => '/status'],
            ])->assertStatus(401);

        // Valid secret, unlinked chat, non-command plain text -> 200 ignored, no job queued
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $whSecret)
            ->postJson('/api/telegram/webhook', [
                'message' => ['chat' => ['id' => 111, 'type' => 'private'], 'text' => 'halo apa kabar'],
            ])
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'ignored' => true]);

        Queue::assertNothingPushed();

        // Valid secret, unlinked chat, /start command -> queued so bot can reply with linking instructions
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $whSecret)
            ->postJson('/api/telegram/webhook', [
                'update_id' => 9001,
                'message' => ['chat' => ['id' => 111, 'type' => 'private'], 'text' => '/start'],
            ])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        Queue::assertPushed(ProcessTelegramUpdateJob::class, 1);
    }

    public function test_webhook_accepts_valid_secret_for_linked_user_and_private_link_command(): void
    {
        $whSecret = TestCredentials::value('wh-sec-2');
        config([
            'telegram.webhook_secret' => $whSecret,
            'telegram.bot_token' => TestCredentials::botToken('100003', 'wh2'),
        ]);

        Queue::fake();

        $user = User::factory()->create(['aktif' => true]);
        $user->telegram_chat_id = '555001';
        $user->save();

        // Linked user message -> dispatches ProcessTelegramUpdateJob
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $whSecret)
            ->postJson('/api/telegram/webhook', [
                'message' => ['chat' => ['id' => 555001, 'type' => 'private'], 'text' => '/status'],
            ])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        // Unlinked private /link command -> dispatches ProcessTelegramUpdateJob
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $whSecret)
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
            'telegram.bot_token' => TestCredentials::botToken('100004', 'link'),
            'telegram.webhook_secret' => TestCredentials::value('wh-sec-3'),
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
        config(['telegram.bot_token' => TestCredentials::botToken('100005', 'poll')]);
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

    public function test_unlinked_chat_receives_linking_guide_for_start_help_and_rejection_for_isolir(): void
    {
        config(['telegram.bot_token' => TestCredentials::botToken('987654321', 'unlinked')]);

        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sent[] = $req->data();
            }
            return Http::response(['ok' => true, 'result' => ['message_id' => count($sent)]], 200);
        });

        $handler = app(\App\Services\TelegramCommandService::class);

        // /start from unlinked chat -> replies with linking instructions
        $handler->handleUpdate([
            'update_id' => 101,
            'message' => [
                'chat' => ['id' => 999888, 'type' => 'private'],
                'text' => '/start',
            ],
        ]);

        // /help from unlinked chat -> replies with linking instructions
        $handler->handleUpdate([
            'update_id' => 102,
            'message' => [
                'chat' => ['id' => 999888, 'type' => 'private'],
                'text' => '/help',
            ],
        ]);

        // /isolir from unlinked chat -> rejected with one-sentence link prompt, no DB confirmation created
        $handler->handleUpdate([
            'update_id' => 103,
            'message' => [
                'chat' => ['id' => 999888, 'type' => 'private'],
                'text' => '/isolir user1@isp tunggakan',
            ],
        ]);

        $this->assertCount(3, $sent);
        $this->assertStringContainsString('/link KODE', $sent[0]['text']);
        $this->assertStringContainsString('/link KODE', $sent[1]['text']);
        $this->assertSame('Akun belum terhubung, gunakan /link KODE.', $sent[2]['text']);
        $this->assertDatabaseCount('telegram_confirmations', 0);
    }

    public function test_bot_token_never_appears_in_logs_and_debug_logs_record_safe_metadata(): void
    {
        $botToken = TestCredentials::botToken('555111222', 'nolog');
        config([
            'telegram.bot_token' => $botToken,
            'telegram.retries' => 0,
        ]);

        $capturedLogs = [];
        Log::listen(function ($entry) use (&$capturedLogs) {
            $capturedLogs[] = json_encode([$entry->level, $entry->message, $entry->context]);
        });

        Http::fake([
            '*/sendMessage' => Http::response([
                'ok' => false,
                'error_code' => 400,
                'description' => "Bad Request at bot{$botToken}/sendMessage",
            ], 400),
        ]);

        app(\App\Services\TelegramCommandService::class)->handleUpdate([
            'update_id' => 777,
            'message' => [
                'chat' => ['id' => 444555, 'type' => 'private'],
                'text' => '/start rahasia_argumen',
            ],
        ]);

        $joined = implode("\n", $capturedLogs);
        $this->assertStringNotContainsString($botToken, $joined);
        $this->assertStringNotContainsString('rahasia_argumen', $joined);
        $this->assertStringContainsString('"update_id":777', $joined);
        $this->assertStringContainsString('"command":"\/start"', $joined);
        $this->assertStringContainsString('"error_code":400', $joined);
    }

    public function test_polling_reports_409_webhook_conflict_and_doctor_diagnoses_modes(): void
    {
        $doctorToken = TestCredentials::botToken('777888999', 'doctor');
        config([
            'telegram.bot_token' => $doctorToken,
            'telegram.mode' => 'polling',
            'app.url' => 'http://localhost',
            'queue.default' => 'database',
        ]);

        // 1. telegram:poll hits 409 Conflict -> prints clear webhook active message
        Http::fake([
            '*/getUpdates' => Http::response([
                'ok' => false,
                'error_code' => 409,
                'description' => "Conflict: can't use getUpdates method while webhook is active",
            ], 409),
        ]);

        $this->artisan('telegram:poll', ['--once' => true])
            ->expectsOutputToContain('HTTP 409 Conflict')
            ->assertExitCode(0);

        // 2. telegram:doctor checks token (not leaked), getMe, getWebhookInfo, and --fix-webhook
        Http::fake([
            '*/getMe' => Http::response([
                'ok' => true,
                'result' => ['id' => 1234567, 'username' => 'isp_billing_bot'],
            ], 200),
            '*/getWebhookInfo' => Http::response([
                'ok' => true,
                'result' => [
                    'url' => 'https://example.test/api/telegram/webhook',
                    'pending_update_count' => 3,
                    'last_error_message' => 'Connection timed out',
                ],
            ], 200),
            '*/deleteWebhook' => Http::response(['ok' => true, 'result' => true], 200),
        ]);

        $this->artisan('telegram:doctor', ['--fix-webhook' => true])
            ->expectsOutputToContain('TERISI')
            ->doesntExpectOutputToContain($doctorToken)
            ->expectsOutputToContain('@isp_billing_bot')
            ->expectsOutputToContain('pending_update_count : 3')
            ->expectsOutputToContain('Webhook berhasil dihapus')
            ->assertExitCode(0);

        // 3. telegram:doctor warns when mode=webhook but APP_URL is not public HTTPS
        config(['telegram.mode' => 'webhook', 'app.url' => 'http://localhost']);
        Http::fake([
            '*/getMe' => Http::response(['ok' => true, 'result' => ['id' => 1, 'username' => 'isp_bot']], 200),
            '*/getWebhookInfo' => Http::response(['ok' => true, 'result' => ['url' => '', 'pending_update_count' => 0]], 200),
        ]);

        $this->artisan('telegram:doctor')
            ->expectsOutputToContain('bukan HTTPS publik')
            ->assertExitCode(0);
    }
}
