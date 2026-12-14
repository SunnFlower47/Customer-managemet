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
use Tests\Support\TestCredentials;
use Tests\TestCase;

class TelegramCommandsAndIsolirConfirmationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        config([
            'telegram.bot_token' => TestCredentials::botToken('100021', 'cmd'),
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
            'password' => TestCredentials::value('cmd-mt'),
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

    public function test_partial_search_handles_single_few_inline_picker_many_not_found_and_tagihan_details(): void
    {
        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sent[] = $req->data();
            }
            return Http::response(['ok' => true], 200);
        });

        $this->makeLinkedUser('admin', 'admin', '500900');
        [$router, $paket, $p1] = $this->createCustomers();

        // Single unique customer for case-insensitive partial test + tagihan details
        $budi = Pelanggan::create([
            'nama' => 'Budi Santoso',
            'pppoe' => 'budi_s@isp',
            'alamat' => 'Jl Melati',
            'no_hp' => '08133333333',
            'paket_id' => $paket->id,
            'mikrotik_id' => $router->id,
            'tanggal_mulai' => now()->subMonths(6),
            'tanggal_pembayaran' => 15,
            'status' => 'aktif',
        ]);

        Pembayaran::create([
            'kode_pembayaran' => 'PAY-UNPAID-1',
            'pelanggan_id' => $budi->id,
            'paket_id' => $paket->id,
            'bulan_tagihan' => now()->month,
            'tahun_tagihan' => now()->year,
            'jumlah' => 175000,
            'status' => 'belum_bayar',
        ]);

        for ($m = 1; $m <= 4; $m++) {
            $past = now()->subMonths($m);
            Pembayaran::create([
                'kode_pembayaran' => "PAY-LUNAS-{$m}",
                'pelanggan_id' => $budi->id,
                'paket_id' => $paket->id,
                'bulan_tagihan' => $past->month,
                'tahun_tagihan' => $past->year,
                'jumlah' => 175000,
                'status' => 'lunas',
                'tanggal_bayar' => $past,
            ]);
        }

        // Create 6 customers matching 'warga' for >5 results test
        for ($i = 1; $i <= 6; $i++) {
            Pelanggan::create([
                'nama' => "Warga Blok {$i}",
                'pppoe' => "warga{$i}@isp",
                'alamat' => 'Perumahan',
                'no_hp' => "081900000{$i}",
                'paket_id' => $paket->id,
                'mikrotik_id' => $router->id,
                'tanggal_mulai' => now()->subMonth(),
                'tanggal_pembayaran' => 10,
                'status' => 'aktif',
            ]);
        }

        $handler = app(TelegramCommandService::class);

        // 1) 1 match (trimmed & case-insensitive partial) -> direct /tagihan detail with package, status, unpaid, total, and last 3 paid
        $handler->handleUpdate($this->msgUpdate(500900, '/tagihan   BUDI  '));
        $tagihanText = $sent[0]['text'];
        $this->assertStringContainsString('Budi Santoso', $tagihanText);
        $this->assertStringContainsString('budi_s@isp', $tagihanText);
        $this->assertStringContainsString('Paket 10 Mbps', $tagihanText);
        $this->assertStringContainsString('AKTIF', $tagihanText);
        $this->assertStringContainsString('Total Tunggakan', $tagihanText);
        $this->assertStringContainsString('175.000', $tagihanText);
        $this->assertStringContainsString('3 Pembayaran Terakhir', $tagihanText);
        $this->assertSame(3, substr_count($tagihanText, 'Lunas:'));

        // 2) 2-5 matches ('alpha') -> numbered list + inline buttons, then clicking button loads detail
        $handler->handleUpdate($this->msgUpdate(500900, '/cek alpha'));
        $this->assertStringContainsString('1. <b>Alpha', $sent[1]['text']);
        $this->assertNotEmpty($sent[1]['reply_markup']['inline_keyboard'] ?? []);
        $pickCallback = $sent[1]['reply_markup']['inline_keyboard'][0][0]['callback_data'];
        $this->assertStringStartsWith('pick:cek:', $pickCallback);

        $handler->handleUpdate($this->callbackUpdate(500900, "pick:cek:{$p1->id}", 'cb-pick-1', 701));
        $this->assertStringContainsString('INFO PELANGGAN', $sent[2]['text']);
        $this->assertStringContainsString('alpha1@isp', $sent[2]['text']);

        // 3) >5 matches ('warga') -> asks for more specific keyword, no inline buttons
        $handler->handleUpdate($this->msgUpdate(500900, '/cek warga'));
        $this->assertStringContainsString('lebih dari 5 hasil', $sent[3]['text']);
        $this->assertArrayNotHasKey('reply_markup', $sent[3]);

        // 4) 0 matches with >40-char query -> truncated to 40 chars + explains search fields + example
        $longQuery = str_repeat('x', 55);
        $handler->handleUpdate($this->msgUpdate(500900, "/cek {$longQuery}"));
        $this->assertStringContainsString(str_repeat('x', 40) . '...', $sent[4]['text']);
        $this->assertStringNotContainsString(str_repeat('x', 45), $sent[4]['text']);
        $this->assertStringContainsString('username PPPoE atau nama', $sent[4]['text']);
        $this->assertStringContainsString('Contoh:', $sent[4]['text']);

        // 5) Empty argument -> usage instructions
        $handler->handleUpdate($this->msgUpdate(500900, '/tagihan'));
        $this->assertStringContainsString('Cara pakai:', $sent[5]['text']);
    }

    public function test_isolir_candidate_picked_from_list_still_requires_two_step_confirmation(): void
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

        $this->makeLinkedUser('admin', 'admin', '500910');
        [$router, , $p1] = $this->createCustomers();

        $mtMock = Mockery::mock(MikrotikService::class);
        $mtMock->shouldReceive('getPppoeSecret')
            ->once()
            ->with(Mockery::on(fn ($r) => $r->id === $router->id), $p1->pppoe)
            ->andReturn(['.id' => '*99', 'name' => $p1->pppoe, 'profile' => 'paket10m', 'disabled' => 'false']);
        $mtMock->shouldReceive('isolateUser')
            ->once()
            ->with(Mockery::on(fn ($r) => $r->id === $router->id), $p1->pppoe, 'ISOLIR')
            ->andReturn(['success' => true]);
        $mtMock->shouldReceive('disconnect')->once();
        $this->app->instance(MikrotikService::class, $mtMock);

        $handler = app(TelegramCommandService::class);

        // Step 1: partial search -> offers inline candidate buttons, NO confirmation token yet, NO isolir execution
        $handler->handleUpdate($this->msgUpdate(500910, '/isolir alpha telat bayar'));
        $this->assertCount(1, $sent);
        $this->assertDatabaseCount('telegram_confirmations', 0);
        $this->assertSame('aktif', $p1->fresh()->status);

        // Step 2: picking candidate from list -> opens 2-step confirmation (creates token), STILL NO isolir execution
        $handler->handleUpdate($this->callbackUpdate(500910, "pick:isolir:{$p1->id}", 'cb-pick-iso', 801));
        $this->assertCount(2, $sent);
        $this->assertStringContainsString('KONFIRMASI ISOLIR', $sent[1]['text']);
        $this->assertStringContainsString('telat bayar', $sent[1]['text']);
        $this->assertDatabaseCount('telegram_confirmations', 1);
        $this->assertSame('aktif', $p1->fresh()->status);

        // Step 3: clicking confirm token -> NOW executes isolir
        $conf = TelegramConfirmation::first();
        $handler->handleUpdate($this->callbackUpdate(500910, "iso:confirm:{$conf->token}", 'cb-confirm-iso', 802));
        $this->assertSame('isolir', $p1->fresh()->status);
        $this->assertNotEmpty($edited);
    }

    public function test_help_displays_commands_dynamically_by_spatie_permissions_and_set_commands_cli(): void
    {
        $sent = [];
        $registeredCommands = null;
        Http::fake(function ($req) use (&$sent, &$registeredCommands) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sent[] = $req->data();
            } elseif (str_contains($req->url(), '/setMyCommands')) {
                $registeredCommands = $req->data()['commands'] ?? [];
            }
            return Http::response(['ok' => true], 200);
        });

        $handler = app(TelegramCommandService::class);

        // 1) Unlinked chat sees ONLY /start, /help, /link
        $handler->handleUpdate($this->msgUpdate(999111, '/help'));
        $this->assertStringContainsString('/start', $sent[0]['text']);
        $this->assertStringContainsString('/help', $sent[0]['text']);
        $this->assertStringContainsString('/link', $sent[0]['text']);
        $this->assertStringNotContainsString('/status', $sent[0]['text']);
        $this->assertStringNotContainsString('/isolir', $sent[0]['text']);

        // 2) Linked user with ONLY view-pelanggan sees /cek, NOT /status, /onu, /tagihan, /isolir
        $limitedUser = User::factory()->create(['aktif' => true]);
        $limitedUser->givePermissionTo('view-pelanggan');
        $limitedUser->telegram_chat_id = '500920';
        $limitedUser->save();

        $handler->handleUpdate($this->msgUpdate(500920, '/help'));
        $this->assertStringContainsString('/cek', $sent[1]['text']);
        $this->assertStringNotContainsString('/status', $sent[1]['text']);
        $this->assertStringNotContainsString('/onu', $sent[1]['text']);
        $this->assertStringNotContainsString('/tagihan', $sent[1]['text']);
        $this->assertStringNotContainsString('/isolir', $sent[1]['text']);

        // 3) Linked admin sees all operational & isolir commands
        $this->makeLinkedUser('admin', 'admin', '500921');
        $handler->handleUpdate($this->msgUpdate(500921, '/help'));
        foreach (['/status', '/cek', '/onu', '/tagihan', '/isolir', '/unisolir'] as $cmd) {
            $this->assertStringContainsString($cmd, $sent[2]['text']);
        }

        // 4) php artisan telegram:set-commands registers command list via setMyCommands
        $this->artisan('telegram:set-commands')
            ->expectsOutputToContain('berhasil didaftarkan')
            ->assertExitCode(0);

        $this->assertIsArray($registeredCommands);
        $names = collect($registeredCommands)->pluck('command')->all();
        $this->assertSame(['start', 'help', 'link', 'status', 'cek', 'onu', 'tagihan', 'isolir', 'unisolir'], $names);
    }
}
