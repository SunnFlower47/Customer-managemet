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

        foreach (['reboot', 'configure terminal', 'show version; reload', 'delete onu 1', 'write memory'] as $badCmd) {
            $this->artisan('olt:probe', [
                'olt' => $olt->kode_olt,
                '--cmd' => $badCmd,
            ])->assertExitCode(1);
        }
    }

    public function test_olt_probe_captures_mib_ii_if_mib_and_masks_sensitive_data_in_storage(): void
    {
        Storage::fake('local');

        $olt = Olt::create([
            'kode_olt' => 'OLT-PROBE-2',
            'nama' => 'OLT Lapangan',
            'ip_address' => '192.168.88.10',
            'snmp_community' => 'super_secret_comm',
            'username' => 'netadmin',
            'password' => 'pass_rahasia',
            'connection_type' => 'snmp',
        ]);

        $fakeSnmp = new FakeSnmpClient();
        $fakeSnmp->scalars = [
            '1.3.6.1.2.1.1.1.0' => 'DEMO-FAKE-OLT at 192.168.88.10 comm super_secret_comm SN ZTEGC8A57F6B',
            '1.3.6.1.2.1.1.2.0' => '1.3.6.1.4.1.999999.1.1',
            '1.3.6.1.2.1.1.3.0' => '123456',
            '1.3.6.1.2.1.1.5.0' => 'OLT-BARAT',
        ];
        $fakeSnmp->walks = [
            '1.3.6.1.2.1.2.2.1.2' => ['1.3.6.1.2.1.2.2.1.2.1' => 'gpon-olt_1/1/1'],
            '1.3.6.1.2.1.2.2.1.8' => ['1.3.6.1.2.1.2.2.1.8.1' => 1],
            '1.3.6.1.4.1.999999.1' => [
                '1.3.6.1.4.1.999999.1.1.1.1.1.1' => 'ZTEGC8A57F6B MAC 00:11:22:33:44:55',
            ],
        ];
        $this->app->instance(SnmpClientInterface::class, $fakeSnmp);

        $telnetMock = Mockery::mock(TelnetClientInterface::class);
        $telnetMock->shouldReceive('execute')
            ->once()
            ->with(Mockery::any(), 'show version')
            ->andReturn('DemoOS Version v1.4 IP 192.168.88.10');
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
        $this->assertStringNotContainsString('192.168.88.10', $content);
        $this->assertStringNotContainsString('super_secret_comm', $content);
        $this->assertStringNotContainsString('ZTEGC8A57F6B', $content);
        $this->assertStringContainsString('xxx.xxx.xxx.10', $content);
        $this->assertStringContainsString('ZTEG****7F6B', $content);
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
}
