<?php

namespace Tests\Feature;

use App\Events\AutoIsolirLimitExceeded;
use App\Events\IsolirFailed;
use App\Events\OltRecovered;
use App\Events\OltUnreachable;
use App\Events\PaymentProofSubmitted;
use App\Events\PelangganIsolated;
use App\Models\IsolirLog;
use App\Models\Mikrotik;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\Paket;
use App\Models\PaymentProof;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\User;
use App\Services\MikrotikService;
use App\Services\OnuEventService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class TelegramAlertsAndGroupingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        config([
            'telegram.bot_token' => TestCredentials::botToken('100020', 'alerts'),
            'telegram.retries' => 0,
            'telegram.alert.cooldown_seconds' => 300,
            'telegram.alert.anti_flap_polls' => 2,
            'telegram.alert.anti_flap_minutes' => 0,
            'telegram.alert.mass_outage_threshold' => 3,
            'telegram.alert.mass_outage_window_seconds' => 120,
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'aktif' => true]);
        $admin->assignRole('admin');
        $admin->telegram_chat_id = '100001';
        $admin->save();
    }

    public function test_onu_alert_enforces_anti_flap_cooldown_and_emits_recovery(): void
    {
        $sentTexts = [];
        Http::fake(function ($req) use (&$sentTexts) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sentTexts[] = $req->data()['text'];
            }
            return Http::response(['ok' => true], 200);
        });

        [$olt, $odp, $pelanggan] = $this->createOltContext('Pelanggan Uji 1', 'user1@isp');
        $onu = Onu::create([
            'olt_id' => $olt->id,
            'odp_id' => $odp->id,
            'pelanggan_id' => $pelanggan->id,
            'serial_number' => 'ZTEG00000001',
            'card' => 1,
            'port' => 1,
            'onu_id' => 1,
            'status' => 'online',
        ]);

        $onuEvents = app(OnuEventService::class);

        // Poll 1: LOS -> blocked by anti-flap (needs 2 polls)
        $onu->update(['status' => 'los']);
        $onuEvents->logLos($onu);
        $this->assertCount(0, $sentTexts);

        // Poll 2: still LOS -> sends 1 single ONU LOS alert
        $onuEvents->logLos($onu);
        $this->assertCount(1, $sentTexts);
        $this->assertStringContainsString('ONU LOS', $sentTexts[0]);
        $this->assertStringContainsString('WIB', $sentTexts[0]);

        // Poll 3: LOS again within cooldown -> suppressed (still 1 alert total)
        $onuEvents->logLos($onu);
        $this->assertCount(1, $sentTexts);

        // Recovery to online -> sends recovery alert once
        $onuEvents->logStatusChange($onu, 'los', 'online');
        $this->assertCount(2, $sentTexts);
        $this->assertStringContainsString('KEMBALI ONLINE', $sentTexts[1]);

        // Repeated online event -> does NOT spam recovery
        $onuEvents->logStatusChange($onu, 'offline', 'online');
        $this->assertCount(2, $sentTexts);
    }

    public function test_mass_outage_groups_pon_onus_into_one_alert_and_recovers(): void
    {
        config([
            'telegram.alert.anti_flap_polls' => 1,
            'telegram.alert.mass_outage_threshold' => 3,
        ]);

        $sentTexts = [];
        Http::fake(function ($req) use (&$sentTexts) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sentTexts[] = $req->data()['text'];
            }
            return Http::response(['ok' => true], 200);
        });

        [$olt, $odp] = $this->createOltContext('Pelanggan Base', 'base@isp');
        $paket = Paket::first();
        $onuEvents = app(OnuEventService::class);

        $onus = [];
        for ($i = 1; $i <= 4; $i++) {
            $cust = Pelanggan::create([
                'nama' => "Pelanggan Mass {$i}",
                'pppoe' => "mass{$i}@isp",
                'alamat' => 'Jl. PON 1',
                'no_hp' => "0812000000{$i}",
                'paket_id' => $paket->id,
                'tanggal_mulai' => now(),
                'tanggal_pembayaran' => 10,
                'status' => 'aktif',
                'odp_id' => $odp->id,
            ]);
            $onus[] = Onu::create([
                'olt_id' => $olt->id,
                'odp_id' => $odp->id,
                'pelanggan_id' => $cust->id,
                'serial_number' => "ZTEGMASS000{$i}",
                'card' => 1,
                'port' => 2,
                'onu_id' => $i,
                'status' => 'online',
            ]);
        }

        foreach ($onus as $onu) {
            $onu->update(['status' => 'los']);
            $onuEvents->logLos($onu);
        }

        // Expect ONU 1 & 2 single alerts + 1 mass outage alert for >= 3 (ONU 4 is suppressed!)
        $massAlerts = collect($sentTexts)->filter(fn ($t) => str_contains($t, 'GANGGUAN MASSAL ONU'));
        $this->assertCount(1, $massAlerts);
        $this->assertStringContainsString('PON 1/2', $massAlerts->first());
        $this->assertCount(3, $sentTexts); // 2 pre-threshold singles + 1 mass outage (NOT 4!)

        // Recover all 4 -> sends single mass recovery once the last one recovers
        foreach ($onus as $onu) {
            $onuEvents->logStatusChange($onu, 'los', 'online');
        }

        $massRecoveries = collect($sentTexts)->filter(fn ($t) => str_contains($t, 'PEMULIHAN GANGGUAN MASSAL ONU'));
        $this->assertCount(1, $massRecoveries);
    }

    public function test_mikrotik_health_alerts_down_after_3_consecutive_failures_and_up_on_recovery(): void
    {
        $sentTexts = [];
        Http::fake(function ($req) use (&$sentTexts) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sentTexts[] = $req->data()['text'];
            }
            return Http::response(['ok' => true], 200);
        });

        $router = Mikrotik::create([
            'nama' => 'CCR-CORE-01',
            'ip_address' => '10.10.10.1',
            'port' => 8728,
            'username' => 'admin',
            'password' => TestCredentials::value('health-mt'),
            'is_active' => true,
            'connection_status' => 'online',
        ]);

        $mock = Mockery::mock(MikrotikService::class);
        $mock->shouldReceive('testConnection')
            ->times(4)
            ->andReturn(
                ['success' => false, 'message' => 'Timed out #1'],
                ['success' => false, 'message' => 'Timed out #2'],
                ['success' => false, 'message' => 'Timed out #3'],
                ['success' => true, 'message' => 'Connection successful!']
            );
        $this->app->instance(MikrotikService::class, $mock);

        // Fail 1 & 2 -> no DOWN alert yet
        $this->artisan('mikrotik:health')->assertExitCode(0);
        $this->artisan('mikrotik:health')->assertExitCode(0);
        $this->assertCount(0, $sentTexts);
        $this->assertSame('offline', $router->fresh()->connection_status);

        // Fail 3 -> DOWN alert sent
        $this->artisan('mikrotik:health')->assertExitCode(0);
        $this->assertCount(1, $sentTexts);
        $this->assertStringContainsString('ROUTER MIKROTIK DOWN', $sentTexts[0]);
        $this->assertStringContainsString('CCR-CORE-01', $sentTexts[0]);

        // Poll 4 recovers -> UP alert sent and status back to online
        $this->artisan('mikrotik:health')->assertExitCode(0);
        $this->assertCount(2, $sentTexts);
        $this->assertStringContainsString('KEMBALI UP', $sentTexts[1]);
        $this->assertSame('online', $router->fresh()->connection_status);
    }

    public function test_other_events_and_overdue_summary_cap_customer_list_at_10(): void
    {
        config(['telegram.alert.anti_flap_polls' => 1]);

        $sentTexts = [];
        Http::fake(function ($req) use (&$sentTexts) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sentTexts[] = $req->data()['text'];
            }
            return Http::response(['ok' => true], 200);
        });

        [$olt, $odp, $pelanggan] = $this->createOltContext('Budi Santoso', 'budi@isp');
        $paket = Paket::first();

        // 1. OLT unreachable + recovered
        OltUnreachable::dispatch($olt, 'SNMP timeout');
        OltRecovered::dispatch($olt);

        // 2. PaymentProofSubmitted
        $bill = Pembayaran::create([
            'kode_pembayaran' => 'PAY-0001',
            'pelanggan_id' => $pelanggan->id,
            'paket_id' => $paket->id,
            'bulan_tagihan' => now()->subMonth()->month,
            'tahun_tagihan' => now()->subMonth()->year,
            'jumlah' => 150000,
            'status' => 'belum_bayar',
        ]);
        $proof = PaymentProof::create([
            'pembayaran_id' => $bill->id,
            'pelanggan_id' => $pelanggan->id,
            'file_path' => 'payment_proofs/test.jpg',
            'file_name' => 'test.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'status' => 'pending',
            'submission_method' => 'website_upload',
        ]);
        PaymentProofSubmitted::dispatch($proof);

        // 3. Isolir success / failure / limit exceeded
        $log = IsolirLog::create([
            'pelanggan_id' => $pelanggan->id,
            'pppoe_username' => $pelanggan->pppoe,
            'action' => 'isolate',
            'mode' => 'profile',
            'reason' => 'Overdue',
            'status' => 'success',
            'isolated_at' => now(),
        ]);
        PelangganIsolated::dispatch($pelanggan, $log, 'Overdue', null);
        IsolirFailed::dispatch($pelanggan, 'isolate', 'Overdue', 'Router offline', null);
        AutoIsolirLimitExceeded::dispatch(25, 20, [$pelanggan->id]);

        // 4. Create 12 overdue customers and run daily summary -> 1 summary message capped at 10 names
        for ($i = 1; $i <= 12; $i++) {
            $c = Pelanggan::create([
                'nama' => "Overdue Cust {$i}",
                'pppoe' => "ov{$i}@isp",
                'alamat' => 'Jl Test',
                'no_hp' => "081900000{$i}",
                'paket_id' => $paket->id,
                'tanggal_mulai' => now()->subMonths(2),
                'tanggal_pembayaran' => max(1, now()->subDays(5)->day),
                'status' => 'aktif',
            ]);
            Pembayaran::create([
                'kode_pembayaran' => "PAY-OV-{$i}",
                'pelanggan_id' => $c->id,
                'paket_id' => $paket->id,
                'bulan_tagihan' => now()->subMonth()->month,
                'tahun_tagihan' => now()->subMonth()->year,
                'jumlah' => 100000,
                'status' => 'belum_bayar',
            ]);
        }

        $this->artisan('billing:send-overdue-summary')->assertExitCode(0);
        // Running a second time on same day should be deduped
        $this->artisan('billing:send-overdue-summary')->assertExitCode(0);

        $this->assertTrue(collect($sentTexts)->contains(fn ($t) => str_contains($t, 'OLT TIDAK TERJANGKAU')));
        $this->assertTrue(collect($sentTexts)->contains(fn ($t) => str_contains($t, 'KONEKSI OLT PULIH')));
        $this->assertTrue(collect($sentTexts)->contains(fn ($t) => str_contains($t, 'BUKTI PEMBAYARAN MASUK')));
        $this->assertTrue(collect($sentTexts)->contains(fn ($t) => str_contains($t, 'ISOLIR PELANGGAN BERHASIL')));
        $this->assertTrue(collect($sentTexts)->contains(fn ($t) => str_contains($t, 'ISOLIR / UNISOLIR GAGAL')));
        $this->assertTrue(collect($sentTexts)->contains(fn ($t) => str_contains($t, 'BATAS AUTO-ISOLIR TERCAPAI')));

        $summaries = collect($sentTexts)->filter(fn ($t) => str_contains($t, 'RINGKASAN HARIAN TAGIHAN OVERDUE'));
        $this->assertCount(1, $summaries);
        $this->assertStringContainsString('...dan 3 pelanggan lainnya', $summaries->first()); // 13 total overdue -> max 10 shown
    }

    protected function createOltContext(string $custName, string $pppoe): array
    {
        $paket = Paket::first() ?? Paket::create([
            'nama_paket' => 'Paket 10M',
            'kecepatan' => '10 Mbps',
            'harga' => 150000,
            'aktif' => true,
        ]);

        $olt = Olt::create([
            'kode_olt' => 'OLT-01',
            'nama' => 'OLT Utama',
            'vendor' => 'ZTE',
            'model' => 'C320',
            'ip_address' => '127.0.0.1',
            'status' => 'online',
            'is_active' => true,
        ]);

        $odc = Odc::create([
            'kode_odc' => 'ODC-01',
            'nama' => 'ODC Pusat',
            'status' => 'aktif',
        ]);

        $odp = Odp::create([
            'kode_odp' => 'ODP-01',
            'nama' => 'ODP Barat',
            'odc_id' => $odc->id,
            'latitude' => -6.5,
            'longitude' => 107.5,
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        $pelanggan = Pelanggan::create([
            'nama' => $custName,
            'pppoe' => $pppoe,
            'alamat' => 'Jl. Merdeka',
            'no_hp' => '08123456789',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->subMonths(3),
            'tanggal_pembayaran' => 10,
            'status' => 'aktif',
            'odp_id' => $odp->id,
        ]);

        return [$olt, $odp, $pelanggan];
    }

    public function test_telegram_test_alert_onu_mass_groups_15_onus_into_single_alert_and_rolls_back(): void
    {
        config([
            'telegram.alert.anti_flap_polls' => 2,
            'telegram.alert.mass_outage_threshold' => 3,
            'telegram.alert.mass_outage_window_seconds' => 120,
            'telegram.alert.cooldown_seconds' => 300,
        ]);

        $sentTexts = [];
        Http::fake(function ($req) use (&$sentTexts) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sentTexts[] = $req->data()['text'];
            }
            return Http::response(['ok' => true], 200);
        });

        $beforePelanggan = Pelanggan::count();
        $beforeOnu = Onu::count();
        $beforeOlt = Olt::count();

        $this->artisan('telegram:test-alert', ['skenario' => 'onu-mass'])
            ->expectsOutputToContain('15 ONU PON 1/1')
            ->assertExitCode(0);

        $this->assertCount(1, $sentTexts);
        $this->assertStringStartsWith('[TEST] ', $sentTexts[0]);
        $this->assertStringContainsString('GANGGUAN MASSAL', $sentTexts[0]);
        $this->assertSame($beforePelanggan, Pelanggan::count());
        $this->assertSame($beforeOnu, Onu::count());
        $this->assertSame($beforeOlt, Olt::count());
    }

    public function test_telegram_test_alert_dedupe_suppresses_repeated_events_and_rolls_back(): void
    {
        config([
            'telegram.alert.anti_flap_polls' => 1,
            'telegram.alert.cooldown_seconds' => 300,
        ]);

        $sentTexts = [];
        Http::fake(function ($req) use (&$sentTexts) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sentTexts[] = $req->data()['text'];
            }
            return Http::response(['ok' => true], 200);
        });

        $this->artisan('telegram:test-alert', ['skenario' => 'dedupe'])
            ->expectsOutputToContain('cooldown aktif = 300 detik')
            ->assertExitCode(0);

        $this->assertCount(1, $sentTexts);
        $this->assertStringStartsWith('[TEST] ', $sentTexts[0]);
        $this->assertSame(0, Olt::count());
    }

    public function test_telegram_test_alert_other_scenarios_execute_without_persisting_data(): void
    {
        $sentTexts = [];
        Http::fake(function ($req) use (&$sentTexts) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sentTexts[] = $req->data()['text'];
            }
            return Http::response(['ok' => true], 200);
        });

        $this->artisan('telegram:test-alert', ['skenario' => 'basic'])->assertExitCode(0);
        $this->artisan('telegram:test-alert', ['skenario' => 'onu-down'])->assertExitCode(0);
        $this->artisan('telegram:test-alert', ['skenario' => 'router-down'])->assertExitCode(0);
        $this->artisan('telegram:test-alert', ['skenario' => 'overdue-summary'])->assertExitCode(0);

        // 1 (basic) + 1 (onu-down) + 2 (router-down: DOWN + UP) + 1 (overdue-summary) = 5 messages
        $this->assertCount(5, $sentTexts);
        foreach ($sentTexts as $text) {
            $this->assertStringStartsWith('[TEST] ', $text);
        }
        $this->assertSame(0, Pelanggan::count());
        $this->assertSame(0, Olt::count());
        $this->assertSame(0, Mikrotik::count());
    }
}
