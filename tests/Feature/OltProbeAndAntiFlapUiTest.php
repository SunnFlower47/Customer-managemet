<?php

namespace Tests\Feature;

use App\Contracts\Olt\SnmpClientInterface;
use App\Contracts\Olt\TelnetClientInterface;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\User;
use App\Services\OltEventService;
use App\Services\OnuEventService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Support\FakeSnmpClient;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class OltProbeAndAntiFlapUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_olt_probe_rejects_non_readonly_cli_commands_before_touching_device(): void
    {
        $olt = Olt::create([
            'kode_olt' => 'OLT-PROBE-1',
            'nama' => 'OLT Probe',
            'ip_address' => '10.50.60.70',
            'vendor' => 'Unknown',
            'connection_type' => 'telnet',
        ]);

        $telnetMock = Mockery::mock(TelnetClientInterface::class);
        $telnetMock->shouldNotReceive('execute');
        $this->app->instance(TelnetClientInterface::class, $telnetMock);

        $badCommands = [
            'reboot',
            'configure terminal',
            'ping 8.8.8.8',
            'enable',
            'show',
            'display',
            'show version; reload',
            'show version && reboot',
            'show version || write memory',
            "show version\nconfigure terminal",
            "show version\rreload",
            'show `whoami`',
            'show $(id)',
            'delete onu 1',
            'write memory',
        ];

        foreach ($badCommands as $badCmd) {
            $this->artisan('olt:probe', [
                'olt' => $olt->kode_olt,
                '--cmd' => $badCmd,
            ])->assertExitCode(1);
        }
    }

    public function test_olt_probe_captures_mib_ii_if_mib_and_masks_sensitive_data_in_storage(): void
    {
        Storage::fake('local');

        $commVal = TestCredentials::value('probe-comm');
        $oltPass = TestCredentials::value('probe-olt');
        $cliComm = TestCredentials::value('probe-ro');
        $cliPass = TestCredentials::value('probe-cli');

        $olt = Olt::create([
            'kode_olt' => 'OLT-PROBE-2',
            'nama' => 'OLT Lapangan',
            'ip_address' => '192.168.88.10',
            'snmp_community' => $commVal,
            'username' => 'netadmin',
            'password' => $oltPass,
            'connection_type' => 'snmp',
        ]);

        Onu::create([
            'olt_id' => $olt->id,
            'serial_number' => 'HWTC99887766',
            'mac_address' => 'AA-BB-CC-DD-EE-FF',
            'nama' => 'Warung Kopi Nusantara',
            'description' => 'Rumah Pak Hendra Jl Veteran 45',
            'card' => 1,
            'port' => 1,
            'onu_id' => 1,
            'status' => 'online',
        ]);

        $fakeSnmp = new FakeSnmpClient();
        $fakeSnmp->scalars = [
            '1.3.6.1.2.1.1.1.0' => "DEMO-FAKE-OLT at 192.168.88.10 comm {$commVal} SN ZTEGC8A57F6B",
            '1.3.6.1.2.1.1.2.0' => '1.3.6.1.4.1.999999.1.1',
            '1.3.6.1.2.1.1.3.0' => '123456',
            '1.3.6.1.2.1.1.5.0' => 'OLT-BARAT',
        ];
        $fakeSnmp->walks = [
            '1.3.6.1.2.1.2.2.1.2' => ['1.3.6.1.2.1.2.2.1.2.1' => 'gpon-olt_1/1/1'],
            '1.3.6.1.2.1.2.2.1.8' => ['1.3.6.1.2.1.2.2.1.8.1' => 1],
            '1.3.6.1.4.1.999999.1' => [
                '1.3.6.1.4.1.999999.1.1.1.1.1.1' => 'ZTEGC8A57F6B MAC 00:11:22:33:44:55',
                '1.3.6.1.4.1.999999.1.1.9.1.1.1' => 'Toko Sembako Mandiri Blok B3',
                '1.3.6.1.4.1.999999.1.1.9.1.1.2' => 'aabb.ccdd.eeff',
            ],
        ];
        $this->app->instance(SnmpClientInterface::class, $fakeSnmp);

        $telnetMock = Mockery::mock(TelnetClientInterface::class);
        $telnetMock->shouldReceive('execute')
            ->once()
            ->with(Mockery::any(), 'show version')
            ->andReturn(implode("\n", [
                'DemoOS Version v1.4 IP 192.168.88.10',
                "snmp-server community {$cliComm}",
                "password {$cliPass}",
                'Name: Budi Santoso Cibatu',
                'Description: Rumah Ibu Siti Jl Merdeka 10',
                'onu 1/1/1:1 "Pelanggan Khusus Rahasia" sn HWTC99887766 mac AA-BB-CC-DD-EE-FF',
                'Warung Kopi Nusantara / Rumah Pak Hendra Jl Veteran 45',
            ]));
        $this->app->instance(TelnetClientInterface::class, $telnetMock);

        $this->artisan('olt:probe', [
            'olt' => $olt->kode_olt,
            '--walk' => '1.3.6.1.4.1.999999.1',
            '--max' => 50,
            '--cmd' => 'show version',
        ])->assertExitCode(0);

        $files = Storage::disk('local')->files('olt-probe');
        $this->assertCount(1, $files);

        $content = Storage::disk('local')->get($files[0]);
        foreach ([
            '192.168.88.10',
            $commVal,
            $cliComm,
            $oltPass,
            $cliPass,
            'ZTEGC8A57F6B',
            'HWTC99887766',
            '00:11:22:33:44:55',
            'AA-BB-CC-DD-EE-FF',
            'aabb.ccdd.eeff',
            'Budi Santoso Cibatu',
            'Rumah Ibu Siti Jl Merdeka 10',
            'Pelanggan Khusus Rahasia',
            'Toko Sembako Mandiri Blok B3',
            'Warung Kopi Nusantara',
            'Rumah Pak Hendra Jl Veteran 45',
        ] as $leaked) {
            $this->assertStringNotContainsString($leaked, $content);
        }
        $this->assertStringContainsString('xxx.xxx.xxx.10', $content);
        $this->assertStringContainsString('ZTEG****7F6B', $content);
        $this->assertStringContainsString('xx:xx:xx:xx:xx:55', $content);
        $this->assertStringContainsString('Name: [REDACTED_TEXT]', $content);
        $this->assertStringContainsString('Description: [REDACTED_TEXT]', $content);
        $this->assertStringContainsString('[REDACTED]', $content);
    }

    public function test_onu_and_olt_event_anti_flap_prevents_single_transient_glitch(): void
    {
        config(['olt.monitoring.anti_flap_polls' => 2]);

        $olt = Olt::create([
            'kode_olt' => 'OLT-FLAP',
            'nama' => 'OLT Anti Flap',
            'ip_address' => '10.1.1.5',
            'connection_type' => 'snmp',
        ]);

        $onu = Onu::create([
            'olt_id' => $olt->id,
            'serial_number' => 'DEMOFLAP0001',
            'card' => 1,
            'port' => 1,
            'onu_id' => 1,
            'status' => 'online',
        ]);

        $onuEvents = app(OnuEventService::class);
        $oltEvents = app(OltEventService::class);

        // 1st transient LOS poll -> suppressed by anti-flap
        $this->assertNull($onuEvents->recordPollStatus($onu, 'online', 'los'));
        $this->assertDatabaseCount('onu_events', 0);

        // 2nd consecutive LOS poll -> commits status_change + los
        $this->assertNotNull($onuEvents->recordPollStatus($onu, 'online', 'los'));
        $this->assertDatabaseHas('onu_events', ['onu_id' => $onu->id, 'event_type' => 'los']);

        // Recovery resolves open event and emits online recovery
        $this->assertNotNull($onuEvents->recordPollStatus($onu, 'los', 'online'));
        $this->assertSame(0, $onu->unresolvedEvents()->count());

        // OLT anti-flap: 1st fail suppressed, 2nd consecutive fail creates connection_lost
        $this->assertNull($oltEvents->recordConnectionStatus($olt, false, 'Timeout 1'));
        $this->assertDatabaseCount('olt_events', 0);
        $this->assertNotNull($oltEvents->recordConnectionStatus($olt, false, 'Timeout 2'));
        $this->assertDatabaseHas('olt_events', ['olt_id' => $olt->id, 'event_type' => 'connection_lost']);

        // Recovery marks resolved + emits connection_restored
        $this->assertNotNull($oltEvents->recordConnectionStatus($olt, true));
        $this->assertDatabaseHas('olt_events', ['olt_id' => $olt->id, 'event_type' => 'connection_restored']);
        $this->assertSame(0, $olt->unresolvedEvents()->count());
    }

    public function test_ui_displays_experimental_limited_and_unsupported_labels_based_on_capabilities(): void
    {
        $this->seed(RolePermissionSeeder::class);
        config([
            'olt.mock_mode' => false,
            'olt.load_fake_profiles' => true,
            'olt.legacy_drivers_enabled' => false,
            'olt.write_enabled' => false,
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'aktif' => true]);
        $admin->assignRole('admin');

        $fakeSnmp = new FakeSnmpClient();
        $fakeSnmp->scalars = [
            '1.3.6.1.2.1.1.1.0' => 'Generic Switch/OLT',
            '1.3.6.1.2.1.1.2.0' => '1.3.6.1.4.1.888888',
            '1.3.6.1.2.1.1.3.0' => '100',
            '1.3.6.1.2.1.1.5.0' => 'OLT-GENERIC',
        ];
        $fakeSnmp->walks = [
            '1.3.6.1.2.1.2.2.1.2' => ['1.3.6.1.2.1.2.2.1.2.1' => 'eth0'],
            '1.3.6.1.2.1.2.2.1.8' => ['1.3.6.1.2.1.2.2.1.8.1' => 1],
        ];
        $this->app->instance(SnmpClientInterface::class, $fakeSnmp);

        // Generic fallback OLT (no matching profile)
        $genericOlt = Olt::create([
            'kode_olt' => 'OLT-GEN-UI',
            'nama' => 'OLT Tanpa Profil',
            'ip_address' => '10.80.1.10',
            'vendor' => 'UnknownVendor',
            'model' => 'X99',
            'connection_type' => 'snmp',
            'status' => 'online',
        ]);

        $resGeneric = $this->actingAs($admin)->get(route('olts.show', $genericOlt));
        $resGeneric->assertStatus(200);
        $resGeneric->assertSee('Terbatas');
        $resGeneric->assertSee('Tidak didukung perangkat ini');

        // Unverified profile (demo_fake has verified: false)
        $expOlt = Olt::create([
            'kode_olt' => 'OLT-EXP-UI',
            'nama' => 'OLT Profil Eksperimental',
            'ip_address' => '10.80.1.20',
            'vendor' => 'DEMO',
            'model' => 'FAKE-OLT-1',
            'connection_type' => 'snmp',
            'status' => 'online',
        ]);

        $resExp = $this->actingAs($admin)->get(route('olts.show', $expOlt));
        $resExp->assertStatus(200);
        $resExp->assertSee('Eksperimental');

        $onu = Onu::create([
            'olt_id' => $expOlt->id,
            'serial_number' => 'DEMOUI0001',
            'card' => 1,
            'port' => 1,
            'onu_id' => 1,
            'status' => 'online',
        ]);

        $resOnu = $this->actingAs($admin)->get(route('onus.show', $onu));
        $resOnu->assertStatus(200);
        $resOnu->assertSee('Tidak didukung perangkat ini');
    }

    public function test_olt_auto_sync_enabled_is_respected_by_commands_and_schedule(): void
    {
        $olt = Olt::create([
            'kode_olt' => 'OLT-SYNC-TOGGLE',
            'nama' => 'OLT Toggle',
            'ip_address' => '10.90.1.5',
            'connection_type' => 'snmp',
            'is_active' => true,
        ]);

        config(['olt.auto_sync_enabled' => false]);

        $realtimeMock = Mockery::mock(\App\Services\OltRealtimeMonitoringService::class);
        $realtimeMock->shouldNotReceive('monitorAllOlts');
        $this->app->instance(\App\Services\OltRealtimeMonitoringService::class, $realtimeMock);

        $syncMock = Mockery::mock(\App\Services\OltSyncService::class);
        $syncMock->shouldNotReceive('sync');
        $this->app->instance(\App\Services\OltSyncService::class, $syncMock);

        $this->artisan('olts:monitor')->assertExitCode(0);
        $this->artisan('olts:sync')->assertExitCode(0);
        $this->artisan('olts:check-unregistered')->assertExitCode(0);

        $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);
        $oltScheduled = collect($schedule->events())->filter(function ($event) {
            return str_contains((string) $event->command, 'olts:monitor')
                || str_contains((string) $event->command, 'olts:sync');
        });
        $this->assertCount(2, $oltScheduled);
        foreach ($oltScheduled as $event) {
            $this->assertFalse($event->filtersPass($this->app));
        }

        // When enabled, commands invoke services normally and schedule filters pass
        config(['olt.auto_sync_enabled' => true]);
        foreach ($oltScheduled as $event) {
            $this->assertTrue($event->filtersPass($this->app));
        }

        $realtimeEnabled = Mockery::mock(\App\Services\OltRealtimeMonitoringService::class);
        $realtimeEnabled->shouldReceive('monitorAllOlts')->once();
        $this->app->instance(\App\Services\OltRealtimeMonitoringService::class, $realtimeEnabled);

        $syncLog = new \App\Models\OltSyncLog(['status' => 'completed', 'new_onus' => 0, 'updated_onus' => 0]);
        $syncEnabled = Mockery::mock(\App\Services\OltSyncService::class);
        $syncEnabled->shouldReceive('sync')->once()->with(Mockery::on(fn ($m) => $m->id === $olt->id))->andReturn($syncLog);
        $this->app->instance(\App\Services\OltSyncService::class, $syncEnabled);

        $this->artisan('olts:monitor')->assertExitCode(0);
        $this->artisan('olts:sync')->assertExitCode(0);
    }
}
