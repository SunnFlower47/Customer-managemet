<?php

namespace App\Console\Commands;

use App\Events\OltUnreachable;
use App\Events\OnuAlertTriggered;
use App\Models\Mikrotik;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\Paket;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\User;
use App\Services\MikrotikService;
use App\Services\TelegramSettingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Throwable;

class TelegramTestAlertCommand extends Command
{
    protected $signature = 'telegram:test-alert
        {skenario : Skenario uji (basic|onu-down|onu-mass|router-down|overdue-summary|dedupe)}';

    protected $description = 'Simulate Telegram alerts locally via real Event -> Listener -> SendTelegramAlertJob -> TelegramService pipeline without touching devices or persisting dummy data';

    public function handle(TelegramSettingService $settings): int
    {
        $scenario = strtolower(trim((string) $this->argument('skenario')));
        $valid = ['basic', 'onu-down', 'onu-mass', 'router-down', 'overdue-summary', 'dedupe'];

        if (!in_array($scenario, $valid, true)) {
            $this->error("Skenario '{$scenario}' tidak dikenal. Pilih: " . implode(', ', $valid));
            return self::FAILURE;
        }

        $linkedCount = User::where('aktif', true)->whereNotNull('telegram_chat_id')->count();
        if ($linkedCount === 0) {
            $this->warn('Belum ada user aktif yang tertaut telegram_chat_id; job akan tetap diproses tanpa penerima.');
        } else {
            $this->info("Penerima aktif tertaut: {$linkedCount} user.");
        }

        $originalQueue = config('queue.default');
        $originalPrefix = config('telegram.test_alert_prefix');
        $originalTesting = config('mikrotik.testing_mode');

        config([
            'queue.default' => 'sync',
            'telegram.test_alert_prefix' => '[TEST]',
            'mikrotik.testing_mode' => true,
        ]);

        DB::beginTransaction();

        try {
            match ($scenario) {
                'basic' => $this->runBasic($settings),
                'onu-down' => $this->runOnuDown($settings),
                'onu-mass' => $this->runOnuMass($settings),
                'router-down' => $this->runRouterDown($settings),
                'overdue-summary' => $this->runOverdueSummary(),
                'dedupe' => $this->runDedupe($settings),
            };

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error("Simulasi '{$scenario}' gagal: " . $e->getMessage());
            return self::FAILURE;
        } finally {
            DB::rollBack();
            config([
                'queue.default' => $originalQueue,
                'telegram.test_alert_prefix' => $originalPrefix,
                'mikrotik.testing_mode' => $originalTesting,
            ]);
        }
    }

    protected function runBasic(TelegramSettingService $settings): void
    {
        $olt = $this->makeSimOlt('TEST-BASIC');
        $antiFlap = max(1, (int) $settings->get('alert_anti_flap_polls', 1));

        for ($i = 0; $i < $antiFlap; $i++) {
            OltUnreachable::dispatch($olt, 'Simulasi alert dasar Telegram ([TEST] basic)');
        }

        $this->info('Skenario [basic] selesai melalui OltUnreachable -> SendOltTelegramAlertListener -> SendTelegramAlertJob.');
    }

    protected function runOnuDown(TelegramSettingService $settings): void
    {
        $olt = $this->makeSimOlt('TEST-ONU-1');
        $odp = $this->makeSimOdp('TEST-ODP-1');
        $paket = $this->makeSimPaket();
        $pelanggan = $this->makeSimPelanggan($paket, $odp, 'Simulasi Pelanggan 1', 'sim1@test.local');
        $onu = $this->makeSimOnu($olt, $odp, $pelanggan, 'TESTSN000001', 1, 1, 1);

        $antiFlap = max(1, (int) $settings->get('alert_anti_flap_polls', 2));
        for ($i = 0; $i < $antiFlap; $i++) {
            OnuAlertTriggered::dispatch($onu, 'los', 'online', 'los');
        }

        $this->info("Skenario [onu-down] selesai ({$antiFlap}x poll untuk melewati anti-flap).");
    }

    protected function runOnuMass(TelegramSettingService $settings): void
    {
        $olt = $this->makeSimOlt('TEST-OLT-MASS');
        $odp = $this->makeSimOdp('TEST-ODP-MASS');
        $paket = $this->makeSimPaket();
        $antiFlap = max(1, (int) $settings->get('alert_anti_flap_polls', 2));

        $onus = [];
        for ($i = 1; $i <= 15; $i++) {
            $pelanggan = $this->makeSimPelanggan($paket, $odp, "Simulasi Mass {$i}", "mass{$i}@test.local");
            $onus[] = $this->makeSimOnu($olt, $odp, $pelanggan, sprintf('TESTMASS%04d', $i), 1, 1, $i);
        }

        for ($poll = 0; $poll < $antiFlap; $poll++) {
            foreach ($onus as $onu) {
                OnuAlertTriggered::dispatch($onu, 'los', 'online', 'los');
            }
        }

        $this->info('Skenario [onu-mass] selesai: 15 ONU PON 1/1 disimulasikan down -> dikelompokkan menjadi 1 alert gangguan massal.');
    }

    protected function runRouterDown(TelegramSettingService $settings): void
    {
        $router = Mikrotik::create([
            'nama' => 'Router Simulasi Test',
            'ip_address' => '127.0.0.1',
            'port' => 8728,
            'username' => 'sim',
            'password' => 'sim',
            'is_active' => true,
            'connection_status' => 'online',
        ]);

        $odp = $this->makeSimOdp('TEST-ODP-RTR');
        $paket = $this->makeSimPaket();
        $this->makeSimPelanggan($paket, $odp, 'Simulasi Router Customer', 'rtr1@test.local', $router);

        $required = max(1, (int) $settings->get('mikrotik_down_consecutive_failures', 3));
        $shouldFail = true;

        $fakeMikrotik = new class($shouldFail) extends MikrotikService {
            public function __construct(private bool &$failFlag)
            {
            }

            public function testConnection(Mikrotik $mikrotik): array
            {
                if ($this->failFlag) {
                    return ['success' => false, 'message' => 'Simulasi router unreachable'];
                }

                return ['success' => true, 'message' => 'Simulasi router online'];
            }
        };

        $hadBinding = app()->bound(MikrotikService::class);
        app()->instance(MikrotikService::class, $fakeMikrotik);

        try {
            for ($i = 0; $i < $required; $i++) {
                Artisan::call('mikrotik:health');
            }

            $shouldFail = false;
            Artisan::call('mikrotik:health');
        } finally {
            if (!$hadBinding) {
                app()->offsetUnset(MikrotikService::class);
            }
        }

        $this->info("Skenario [router-down] selesai ({$required}x gagal -> alert DOWN, lalu 1x pulih -> alert UP).");
    }

    protected function runOverdueSummary(): void
    {
        $odp = $this->makeSimOdp('TEST-ODP-INV');
        $paket = $this->makeSimPaket();
        $pelanggan = $this->makeSimPelanggan($paket, $odp, 'Simulasi Overdue 1', 'overdue1@test.local');

        $past = now()->subMonths(2);
        Pembayaran::create([
            'kode_pembayaran' => 'TEST-INV-' . uniqid(),
            'pelanggan_id' => $pelanggan->id,
            'paket_id' => $paket->id,
            'bulan_tagihan' => $past->month,
            'tahun_tagihan' => $past->year,
            'jumlah' => 150000,
            'status' => 'belum_bayar',
        ]);

        Artisan::call('billing:send-overdue-summary');
        $this->info('Skenario [overdue-summary] selesai melalui billing:send-overdue-summary.');
    }

    protected function runDedupe(TelegramSettingService $settings): void
    {
        $olt = $this->makeSimOlt('TEST-DEDUPE');
        $cooldown = max(0, (int) $settings->get('alert_cooldown_seconds', 300));
        $antiFlap = max(1, (int) $settings->get('alert_anti_flap_polls', 1));

        // 5x consecutive identical events -> only 1 message emitted; 4 suppressed by cooldown
        $totalEvents = max(5, $antiFlap + 4);
        for ($i = 0; $i < $totalEvents; $i++) {
            OltUnreachable::dispatch($olt, 'Simulasi kejadian berulang (dedupe)');
        }

        $this->info("Skenario [dedupe] selesai: {$totalEvents}x kejadian berturut-turut, cooldown aktif = {$cooldown} detik.");
    }

    protected function makeSimOlt(string $code): Olt
    {
        return Olt::create([
            'kode_olt' => $code . '-' . substr(uniqid(), -4),
            'nama' => "OLT {$code}",
            'vendor' => 'DEMO',
            'model' => 'FAKE-OLT-1',
            'ip_address' => '127.0.0.1',
            'connection_type' => 'snmp',
            'status' => 'online',
            'is_active' => true,
        ]);
    }

    protected function makeSimOdp(string $code): Odp
    {
        return Odp::create([
            'kode_odp' => $code . '-' . substr(uniqid(), -4),
            'nama' => "ODP {$code}",
            'latitude' => -6.5,
            'longitude' => 107.5,
            'kapasitas' => 16,
            'port_terpakai' => 0,
            'status' => 'aktif',
        ]);
    }

    protected function makeSimPaket(): Paket
    {
        return Paket::create([
            'nama_paket' => 'Paket Simulasi 10M',
            'kecepatan' => '10 Mbps',
            'harga' => 150000,
            'aktif' => true,
        ]);
    }

    protected function makeSimPelanggan(Paket $paket, Odp $odp, string $nama, string $pppoe, ?Mikrotik $mikrotik = null): Pelanggan
    {
        return Pelanggan::create([
            'nama' => $nama,
            'pppoe' => $pppoe,
            'alamat' => 'Jl. Simulasi No. 1',
            'no_hp' => '081200000000',
            'paket_id' => $paket->id,
            'odp_id' => $odp->id,
            'mikrotik_id' => $mikrotik?->id,
            'tanggal_mulai' => now(),
            'tanggal_pembayaran' => 10,
            'status' => 'aktif',
        ]);
    }

    protected function makeSimOnu(Olt $olt, Odp $odp, Pelanggan $pelanggan, string $sn, int $card, int $port, int $onuId): Onu
    {
        return Onu::create([
            'olt_id' => $olt->id,
            'odp_id' => $odp->id,
            'pelanggan_id' => $pelanggan->id,
            'serial_number' => $sn,
            'card' => $card,
            'port' => $port,
            'onu_id' => $onuId,
            'status' => 'los',
        ]);
    }
}
