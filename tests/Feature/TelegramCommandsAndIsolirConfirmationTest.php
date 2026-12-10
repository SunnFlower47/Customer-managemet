<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\Mikrotik;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\Paket;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\TelegramConfirmation;
use App\Models\User;
use App\Services\MikrotikService;
use App\Services\TelegramCommandService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class TelegramCommandsAndIsolirConfirmationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        config([
            'telegram.bot_token' => 'bot-test-token',
            'telegram.retries' => 0,
            'telegram.confirmation_ttl_seconds' => 60,
            'telegram.action_rate_limit_per_hour' => 20,
        ]);
    }

    public function test_read_only_commands_status_cek_onu_and_tagihan(): void
    {
        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sent[] = $req->data();
            }
            return Http::response(['ok' => true], 200);
        });

        $admin = $this->makeLinkedUser('admin', 'admin', '500100');
        [$router, $paket, $pelanggan1, $pelanggan2] = $this->createCustomers();

        $olt = Olt::create([
            'kode_olt' => 'OLT-R1',
            'nama' => 'OLT Timur',
            'vendor' => 'ZTE',
            'model' => 'C320',
            'ip_address' => '127.0.0.1',
            'status' => 'online',
            'is_active' => true,
        ]);

        Onu::create([
            'olt_id' => $olt->id,
            'pelanggan_id' => $pelanggan1->id,
            'serial_number' => 'ZTEG11223344',
            'card' => 1,
            'port' => 3,
            'onu_id' => 7,
            'rx_power' => -21.5,
            'tx_power' => 2.1,
            'status' => 'online',
        ]);

        Pembayaran::create([
            'kode_pembayaran' => 'PAY-TAG-1',
            'pelanggan_id' => $pelanggan1->id,
            'paket_id' => $paket->id,
            'bulan_tagihan' => now()->month,
            'tahun_tagihan' => now()->year,
            'jumlah' => 175000,
            'status' => 'belum_bayar',
        ]);

        $handler = app(TelegramCommandService::class);

        $handler->handleUpdate($this->msgUpdate(500100, '/status'));
        $handler->handleUpdate($this->msgUpdate(500100, '/cek alpha')); // ambiguous (alpha1 & alpha2)
        $handler->handleUpdate($this->msgUpdate(500100, '/cek alpha1@isp')); // exact
        $handler->handleUpdate($this->msgUpdate(500100, '/onu ZTEG11223344'));
        $handler->handleUpdate($this->msgUpdate(500100, '/tagihan alpha1@isp'));

        $this->assertStringContainsString('STATUS JARINGAN', $sent[0]['text']);
        $this->assertStringContainsString('1 UP / 0 DOWN', $sent[0]['text']);

        $this->assertStringContainsString('cocok dengan beberapa pelanggan', $sent[1]['text']);
        $this->assertStringContainsString('alpha1@isp', $sent[2]['text']);
        $this->assertStringContainsString('-21.5', $sent[3]['text']);
        $this->assertStringContainsString('175.000', $sent[4]['text']);
    }

    public function test_user_without_isolir_pelanggan_permission_is_rejected(): void
    {
        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sent[] = $req->data();
            }
            return Http::response(['ok' => true], 200);
        });

        // Operator role does NOT have 'isolir-pelanggan' permission
        $operator = $this->makeLinkedUser('operator', 'operator', '500200');
        [, , $pelanggan] = $this->createCustomers();

        app(TelegramCommandService::class)->handleUpdate(
            $this->msgUpdate(500200, "/isolir {$pelanggan->pppoe} telat bayar")
        );

        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Akses ditolak', $sent[0]['text']);
        $this->assertDatabaseCount('telegram_confirmations', 0);
        $this->assertDatabaseHas('audit_trails', [
            'user_id' => $operator->id,
            'event' => 'telegram_isolir_permission_denied',
        ]);
    }

    public function test_isolir_rejects_ambiguous_partial_search_without_confirmation_token(): void
    {
        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sent[] = $req->data();
            }
            return Http::response(['ok' => true], 200);
        });

        $this->makeLinkedUser('admin', 'admin', '500300');
        $this->createCustomers();

        // Partial 'alpha' matches alpha1@isp and alpha2@isp -> rejected with list
        app(TelegramCommandService::class)->handleUpdate(
            $this->msgUpdate(500300, '/isolir alpha')
        );

        $this->assertCount(1, $sent);
        $this->assertStringContainsString('exact match', $sent[0]['text']);
        $this->assertStringContainsString('alpha1@isp', $sent[0]['text']);
        $this->assertStringContainsString('alpha2@isp', $sent[0]['text']);
        $this->assertDatabaseCount('telegram_confirmations', 0);
    }

    public function test_two_step_isolir_and_unisolir_confirmation_succeeds_and_audits(): void
    {
        $sent = [];
        $edited = [];
        Http::fake(function ($req) use (&$sent, &$edited) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sent[] = $req->data();
            } elseif (str_contains($req->url(), '/editMessageText')) {
                $edited[] = $req->data();
            }
            return Http::response(['ok' => true], 200);
        });

        $admin = $this->makeLinkedUser('admin', 'admin', '500400');
        [$router, , $pelanggan] = $this->createCustomers();

        $mock = Mockery::mock(MikrotikService::class);
        $mock->shouldReceive('getPppoeSecret')
            ->twice()
            ->with(Mockery::on(fn ($r) => $r->id === $router->id), 'alpha1@isp')
            ->andReturn(['.id' => '*1', 'name' => 'alpha1@isp', 'profile' => 'paket-10m', 'disabled' => 'false']);
        $mock->shouldReceive('isolateUser')
            ->once()
            ->with(Mockery::on(fn ($r) => $r->id === $router->id), 'alpha1@isp', 'ISOLIR')
            ->andReturn(['success' => true]);
        $mock->shouldReceive('unisolateUser')
            ->once()
            ->with(Mockery::on(fn ($r) => $r->id === $router->id), 'alpha1@isp', 'paket-10m', false)
            ->andReturn(['success' => true]);
        $mock->shouldReceive('disconnect')->twice();
        $this->app->instance(MikrotikService::class, $mock);

        $handler = app(TelegramCommandService::class);

        // Step 1: Request isolir -> returns inline confirmation keyboard
        $handler->handleUpdate($this->msgUpdate(500400, '/isolir alpha1@isp nunggak'));

        $confirmation = TelegramConfirmation::firstOrFail();
        $this->assertSame('isolir', $confirmation->action);
        $this->assertSame('aktif', $pelanggan->fresh()->status); // NOT changed yet before confirm!
        $this->assertArrayHasKey('reply_markup', $sent[0]);

        // Step 2: Click Konfirmasi callback -> isolates & logs audit trail with chat_id
        $handler->handleUpdate($this->callbackUpdate(500400, "iso:confirm:{$confirmation->token}", 'cb-1', 10));

        $this->assertSame('isolir', $pelanggan->fresh()->status);
        $this->assertNotNull($confirmation->fresh()->used_at);
        $this->assertNotEmpty($edited);
        $this->assertDatabaseHas('audit_trails', [
            'user_id' => $admin->id,
            'event' => 'telegram_isolir',
            'auditable_id' => $pelanggan->id,
            'tags' => 'telegram_bot',
        ]);

        // Unisolir flow via 2-step confirmation
        $handler->handleUpdate($this->msgUpdate(500400, '/unisolir alpha1@isp'));
        $unisoConf = TelegramConfirmation::where('action', 'unisolir')->firstOrFail();
        $handler->handleUpdate($this->callbackUpdate(500400, "iso:confirm:{$unisoConf->token}", 'cb-2', 11));

        $this->assertSame('aktif', $pelanggan->fresh()->status);
        $this->assertDatabaseHas('audit_trails', [
            'user_id' => $admin->id,
            'event' => 'telegram_unisolir',
            'auditable_id' => $pelanggan->id,
        ]);
    }

    public function test_confirmation_token_cannot_be_reused_expired_or_clicked_by_another_chat(): void
    {
        $answers = [];
        Http::fake(function ($req) use (&$answers) {
            if (str_contains($req->url(), '/answerCallbackQuery')) {
                $answers[] = $req->data();
            }
            return Http::response(['ok' => true], 200);
        });

        $admin1 = $this->makeLinkedUser('admin', 'admin1', '500500');
        $admin2 = $this->makeLinkedUser('admin', 'admin2', '500600');
        [$router, , $pelanggan] = $this->createCustomers();

        $mock = Mockery::mock(MikrotikService::class);
        $mock->shouldReceive('getPppoeSecret')->once()->andReturn(['.id' => '*1', 'name' => 'alpha1@isp', 'profile' => 'default', 'disabled' => 'false']);
        $mock->shouldReceive('isolateUser')->once()->andReturn(['success' => true]);
        $mock->shouldReceive('disconnect')->once();
        $this->app->instance(MikrotikService::class, $mock);

        $handler = app(TelegramCommandService::class);
        $handler->handleUpdate($this->msgUpdate(500500, '/isolir alpha1@isp'));
        $token = TelegramConfirmation::firstOrFail();

        // Wrong chat / user tries to confirm admin1's token -> rejected
        $handler->handleUpdate($this->callbackUpdate(500600, "iso:confirm:{$token->token}", 'cb-wrong', 20));
        $this->assertStringContainsString('tidak valid', $answers[0]['text']);
        $this->assertSame('aktif', $pelanggan->fresh()->status);

        // Admin1 confirms -> succeeds once
        $handler->handleUpdate($this->callbackUpdate(500500, "iso:confirm:{$token->token}", 'cb-ok', 21));
        $this->assertSame('isolir', $pelanggan->fresh()->status);

        // Reuse attempt -> rejected
        $handler->handleUpdate($this->callbackUpdate(500500, "iso:confirm:{$token->token}", 'cb-reuse', 22));
        $this->assertStringContainsString('sudah pernah digunakan', $answers[2]['text']);

        // Expired token test (>60 seconds)
        $handler->handleUpdate($this->msgUpdate(500500, '/unisolir alpha1@isp'));
        $expiredToken = TelegramConfirmation::where('action', 'unisolir')->firstOrFail();
        $this->travel(65)->seconds();

        $handler->handleUpdate($this->callbackUpdate(500500, "iso:confirm:{$expiredToken->token}", 'cb-exp', 23));
        $this->assertStringContainsString('kadaluarsa', $answers[3]['text']);
        $this->assertSame('isolir', $pelanggan->fresh()->status);
    }

    public function test_hourly_action_rate_limit_blocks_excessive_commands(): void
    {
        config(['telegram.action_rate_limit_per_hour' => 2]);

        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sent[] = $req->data();
            }
            return Http::response(['ok' => true], 200);
        });

        $admin = $this->makeLinkedUser('admin', 'admin', '500700');
        [, , $pelanggan] = $this->createCustomers();

        for ($i = 1; $i <= 2; $i++) {
            AuditTrail::create([
                'user_type' => User::class,
                'user_id' => $admin->id,
                'event' => 'telegram_isolir',
                'auditable_type' => Pelanggan::class,
                'auditable_id' => $pelanggan->id,
                'tags' => 'telegram_bot',
            ]);
        }

        app(TelegramCommandService::class)->handleUpdate($this->msgUpdate(500700, '/isolir alpha1@isp'));

        $this->assertStringContainsString('Batas 2 aksi isolir/unisolir per jam tercapai', $sent[0]['text']);
        $this->assertDatabaseCount('telegram_confirmations', 0);
    }

    protected function makeLinkedUser(string $role, string $name, string $chatId): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'role' => $role,
            'aktif' => true,
        ]);
        $user->assignRole($role);
        $user->telegram_chat_id = $chatId;
        $user->save();

        return $user;
    }

    protected function createCustomers(): array
    {
        $router = Mikrotik::create([
            'nama' => 'Router-A',
            'ip_address' => '10.0.0.1',
            'port' => 8728,
            'username' => 'admin',
            'password' => 'secret',
            'isolir_profile' => 'ISOLIR',
            'is_active' => true,
            'connection_status' => 'online',
        ]);

        $paket = Paket::create([
            'nama_paket' => 'Paket 10 Mbps',
            'kecepatan' => '10 Mbps',
            'harga' => 175000,
            'aktif' => true,
        ]);

        $p1 = Pelanggan::create([
            'nama' => 'Alpha Satu',
            'pppoe' => 'alpha1@isp',
            'alamat' => 'Jl 1',
            'no_hp' => '08111111111',
            'paket_id' => $paket->id,
            'mikrotik_id' => $router->id,
            'tanggal_mulai' => now()->subMonth(),
            'tanggal_pembayaran' => 10,
            'status' => 'aktif',
        ]);

        $p2 = Pelanggan::create([
            'nama' => 'Alpha Dua',
            'pppoe' => 'alpha2@isp',
            'alamat' => 'Jl 2',
            'no_hp' => '08222222222',
            'paket_id' => $paket->id,
            'mikrotik_id' => $router->id,
            'tanggal_mulai' => now()->subMonth(),
            'tanggal_pembayaran' => 10,
            'status' => 'aktif',
        ]);

        return [$router, $paket, $p1, $p2];
    }

    protected function msgUpdate(int $chatId, string $text): array
    {
        return [
            'update_id' => random_int(1, 999999),
            'message' => [
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'text' => $text,
            ],
        ];
    }

    protected function callbackUpdate(int $chatId, string $data, string $cbId, int $msgId): array
    {
        return [
            'update_id' => random_int(1, 999999),
            'callback_query' => [
                'id' => $cbId,
                'from' => ['id' => $chatId],
                'message' => [
                    'message_id' => $msgId,
                    'chat' => ['id' => $chatId, 'type' => 'private'],
                ],
                'data' => $data,
            ],
        ];
    }
}
