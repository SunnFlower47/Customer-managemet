<?php

namespace Tests\Feature;

use App\Contracts\Olt\SnmpClientInterface;
use App\Contracts\Olt\TelnetClientInterface;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\Paket;
use App\Models\Pelanggan;
use App\Models\User;
use App\Services\Olt\Profiles\ProfileDataMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeSnmpClient;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class OltProfileVerifyCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function makeFakeTelnet(string $output): TelnetClientInterface
    {
        return new class ($output) implements TelnetClientInterface {
            public function __construct(private string $output)
            {
            }

            public function execute(Olt $olt, string $command, array $options = []): string
            {
                return $this->output;
            }

            public function executeBatch(Olt $olt, array $commands, array $options = []): array
            {
                $res = [];
                foreach ($commands as $cmd) {
                    $res[$cmd] = $this->output;
                }
                return $res;
            }
        };
    }

    public function test_verify_command_passes_masks_pii_and_never_modifies_verified_flag(): void
    {
        Storage::fake('local');

        $commVal = TestCredentials::value('vrf-comm');
        $olt = Olt::create([
            'kode_olt' => 'OLT-VRF-PASS',
            'nama' => 'OLT Verify Pass',
            'ip_address' => '10.22.33.44',
            'port' => 161,
            'snmp_community' => $commVal,
            'snmp_version' => '2c',
            'vendor' => 'ZTE',
            'model' => 'C600',
            'profile_id' => 'zte_c600_titan',
            'connection_type' => 'snmp',
            'status' => 'online',
        ]);

        $idx = ProfileDataMapper::encodeIndex(1, 3, 'zte_1082');
        $fakeSnmp = new FakeSnmpClient([
            '1.3.6.1.2.1.1.1.0' => 'ZTE Titan C600 V1.2.2',
            '1.3.6.1.2.1.1.2.0' => '1.3.6.1.4.1.3902.1082.1001.600.1',
            "1.3.6.1.2.1.31.1.1.1.1.{$idx}" => 'gpon_olt-1/1/3',
            "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3.{$idx}.5" => 'Hex-STRING: 5A 54 45 47 12 34 56 78',
            "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.8.{$idx}.5" => 'F670L',
            "1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.2.{$idx}.5" => 'Budi Santoso VIP',
            "1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.3.{$idx}.5" => 'Jl Merdeka No 99 Budi Santoso',
            "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4.{$idx}.5" => '4',    // online
            "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.{$idx}.5.1" => '5300', // -19.4 dBm
        ]);

        $this->app->instance(SnmpClientInterface::class, $fakeSnmp);
        $this->app->instance(TelnetClientInterface::class, $this->makeFakeTelnet("gpon_onu-1/1/3:5      -19.50(dbm)\n"));

        $this->artisan('olt:profile:verify', ['olt' => 'OLT-VRF-PASS', '--limit' => 20])
            ->expectsOutputToContain('Status Keseluruhan: PASS')
            ->assertExitCode(0);

        $files = Storage::disk('local')->files('olt-verify');
        $this->assertCount(1, $files);

        $json = Storage::disk('local')->get($files[0]);
        $this->assertStringNotContainsString('10.22.33.44', $json);
        $this->assertStringNotContainsString($commVal, $json);
        $this->assertStringNotContainsString('ZTEG12345678', $json);
        $this->assertStringNotContainsString('Budi Santoso', $json);

        $decoded = json_decode($json, true);
        $this->assertFalse($decoded['verified_modified']);
        $this->assertFalse($decoded['profile']['verified']);
        $this->assertSame('PASS', $decoded['checks']['conflict_6_rx_snmp_vs_cli']['status']);
        $this->assertSame('PASS', $decoded['checks']['cross_check_snmp_vs_cli_count']['status']);
    }

    public function test_verify_command_reports_warn_on_dual_subtree_ambiguity(): void
    {
        Storage::fake('local');

        $olt = Olt::create([
            'kode_olt' => 'OLT-VRF-WARN',
            'nama' => 'OLT Verify Warn',
            'ip_address' => '10.22.33.45',
            'port' => 161,
            'snmp_community' => 'public',
            'snmp_version' => '2c',
            'vendor' => 'ZTE',
            'model' => 'C320',
            'connection_type' => 'snmp',
            'status' => 'online',
        ]);

        $idx1012 = ProfileDataMapper::encodeIndex(1, 1, 'zte_1012');
        $idx1082 = ProfileDataMapper::encodeIndex(1, 1, 'zte_1082');

        $fakeSnmp = new FakeSnmpClient([
            '1.3.6.1.2.1.1.1.0' => 'ZXA10 C320 V2.1.0',
            '1.3.6.1.2.1.1.2.0' => '1.3.6.1.4.1.3902.1015.1000',
            "1.3.6.1.2.1.31.1.1.1.1.{$idx1082}" => 'gpon-olt_1/1/1',
            "1.3.6.1.4.1.3902.1012.3.28.2.1.4.{$idx1012}.1" => '3',
            "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4.{$idx1082}.1" => '4',
            "1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.18.{$idx1082}.1" => '1,ZTEGAAAABBBB',
            "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.{$idx1082}.1.1" => '5300',
        ]);

        $this->app->instance(SnmpClientInterface::class, $fakeSnmp);
        $this->app->instance(TelnetClientInterface::class, $this->makeFakeTelnet("gpon-onu_1/1/1:1      -19.40(dbm)\n"));

        $this->artisan('olt:profile:verify', ['olt' => 'OLT-VRF-WARN'])
            ->expectsOutputToContain('Status Keseluruhan: WARN')
            ->expectsOutputToContain('[WARN] conflict_1_subtree')
            ->assertExitCode(0);
    }

    public function test_verify_command_reports_fail_when_zero_onus_found(): void
    {
        Storage::fake('local');

        $olt = Olt::create([
            'kode_olt' => 'OLT-VRF-FAIL',
            'nama' => 'OLT Verify Fail',
            'ip_address' => '10.22.33.46',
            'port' => 161,
            'snmp_community' => 'public',
            'snmp_version' => '2c',
            'vendor' => 'ZTE',
            'model' => 'C300',
            'profile_id' => 'zte_c3xx_mib1012',
            'connection_type' => 'snmp',
            'status' => 'online',
        ]);

        $fakeSnmp = new FakeSnmpClient([
            '1.3.6.1.2.1.1.1.0' => 'ZXA10 C300',
            '1.3.6.1.2.1.1.2.0' => '1.3.6.1.4.1.3902.1012.1',
        ]);

        $this->app->instance(SnmpClientInterface::class, $fakeSnmp);

        $this->artisan('olt:profile:verify', ['olt' => 'OLT-VRF-FAIL'])
            ->expectsOutputToContain('Status Keseluruhan: FAIL')
            ->expectsOutputToContain('[FAIL] onu_count')
            ->assertExitCode(1);
    }

    public function test_minimal_ui_shows_profile_dropdown_and_active_profile_badges(): void
    {
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('view-olt', 'web');
        Permission::findOrCreate('manage-olt', 'web');

        $user = User::factory()->create();
        $user->givePermissionTo(['view-olt', 'manage-olt']);

        $this->actingAs($user)
            ->get(route('olts.create'))
            ->assertOk()
            ->assertSee('Auto-detect (Otomatis)')
            ->assertSee('zte_c3xx_mib1012')
            ->assertSee('zte_c600_titan');

        $olt = Olt::create([
            'kode_olt' => 'OLT-UI-01',
            'nama' => 'OLT UI Test',
            'ip_address' => '10.50.0.10',
            'port' => 161,
            'snmp_community' => 'public',
            'snmp_version' => '2c',
            'vendor' => 'ZTE',
            'model' => 'C600',
            'profile_id' => 'zte_c600_titan',
            'connection_type' => 'snmp',
            'status' => 'online',
        ]);

        $this->app->instance(SnmpClientInterface::class, new FakeSnmpClient([
            '1.3.6.1.2.1.1.1.0' => 'ZTE Titan C600',
            '1.3.6.1.2.1.1.2.0' => '1.3.6.1.4.1.3902.1082.1001.600.1',
            '1.3.6.1.2.1.1.3.0' => '100',
            '1.3.6.1.2.1.1.5.0' => 'OLT-UI-01',
        ]));

        $this->actingAs($user)
            ->get(route('olts.show', $olt))
            ->assertOk()
            ->assertSee('Profil: zte_c600_titan')
            ->assertSee('Manual')
            ->assertSee('Confidence:');
    }

    public function test_onu_show_edit_info_search_handles_apostrophe_names_and_isolir_customers(): void
    {
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('view-onu', 'web');
        Permission::findOrCreate('manage-onu', 'web');

        $user = User::factory()->create();
        $user->givePermissionTo(['view-onu', 'manage-onu']);

        $paket = Paket::create([
            'nama_paket' => 'PAKET 10M',
            'harga' => 150000,
            'aktif' => true,
        ]);

        // Name with apostrophe & status 'isolir' that previously broke data-options='...' and status filter
        Pelanggan::create([
            'nama' => "Ma'ruf Sa'adah",
            'pppoe' => 'maruf@ciater',
            'alamat' => 'Kp Ciater',
            'no_hp' => '081234567890',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_pembayaran' => 10,
            'status' => 'isolir',
        ]);

        $olt = Olt::create([
            'kode_olt' => 'OLT-ONU-UI',
            'nama' => 'OLT ONU Test',
            'ip_address' => '127.0.0.1',
            'port' => 161,
            'vendor' => 'ZTE',
            'model' => 'C320',
            'connection_type' => 'snmp',
            'status' => 'online',
        ]);

        $onu = Onu::create([
            'olt_id' => $olt->id,
            'serial_number' => 'ZTEG12349999',
            'nama' => 'ONU Test',
            'status' => 'online',
        ]);

        $res = $this->actingAs($user)
            ->get(route('onus.show', $onu))
            ->assertOk()
            ->assertSee('id="onu-pelanggan-search-options"', false)
            ->assertSee('maruf@ciater');

        // Extract JSON from script tag and ensure valid JSON even with apostrophes
        preg_match('/<script type="application\/json" id="onu-pelanggan-search-options">(.*?)<\/script>/s', $res->getContent(), $m);
        $this->assertNotEmpty($m[1] ?? '');
        $parsed = json_decode($m[1], true);
        $this->assertIsArray($parsed);
        $this->assertSame("Ma'ruf Sa'adah", $parsed[0]['label']);
        $this->assertSame('maruf@ciater', $parsed[0]['subtitle']);
    }
}
