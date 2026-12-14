<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\Mikrotik;
use App\Models\MikrotikPppoeUser;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\OnuService;
use App\Models\User;
use App\Services\MikrotikService;
use App\Services\OltMonitoringService;
use App\Services\OnuConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeRouterOsStream;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class Bug6SecretsAuditAndLastSeenTest extends TestCase
{
    use RefreshDatabase;

    public function test_auditable_excludes_secret_fields_from_audit_trails(): void
    {
        $olt = Olt::create([
            'kode_olt' => 'OLT-SEC-1',
            'nama' => 'OLT Audit Test',
            'ip_address' => '10.50.0.1',
            'port' => 23,
            'snmp_community' => TestCredentials::value('snmp-rw'),
            'connection_type' => 'telnet',
            'username' => 'zte',
            'password' => TestCredentials::value('telnet-olt'),
        ]);

        $onu = Onu::create([
            'olt_id' => $olt->id,
            'serial_number' => 'ZTEGCAUDIT01',
            'card' => 1,
            'port' => 1,
            'onu_id' => 1,
            'is_registered' => true,
        ]);

        OnuService::create([
            'onu_id' => $onu->id,
            'service_id' => 1,
            'wan_mode' => 'pppoe',
            'vlan_id' => 100,
            'pppoe_username' => 'pelanggan01',
            'pppoe_password' => TestCredentials::value('pppoe-01'),
            'wifi_config' => [
                'enabled' => true,
                'ssid' => 'ClientWiFi',
                'password' => TestCredentials::value('wifi-01'),
            ],
        ]);

        $trails = AuditTrail::all();
        $this->assertNotEmpty($trails);

        foreach ($trails as $trail) {
            $new = $trail->new_values ?? [];
            $old = $trail->old_values ?? [];

            $this->assertArrayNotHasKey('password', $new);
            $this->assertArrayNotHasKey('password', $old);
            $this->assertArrayNotHasKey('snmp_community', $new);
            $this->assertArrayNotHasKey('snmp_community', $old);
            $this->assertArrayNotHasKey('pppoe_password', $new);
            $this->assertArrayNotHasKey('pppoe_password', $old);

            if (isset($new['wifi_config']['password'])) {
                $this->assertNotSame(TestCredentials::value('wifi-01'), $new['wifi_config']['password']);
            }
        }
    }

    public function test_onu_configuration_service_redacts_passwords_in_logs(): void
    {
        $olt = Olt::create([
            'kode_olt' => 'OLT-LOG-1',
            'nama' => 'OLT Log Redact',
            'ip_address' => '10.50.0.2',
            'port' => 161,
            'vendor' => 'Huawei',
            'model' => 'MA5600T',
            'connection_type' => 'snmp',
        ]);

        $onu = Onu::create([
            'olt_id' => $olt->id,
            'serial_number' => 'HWTC00000001',
            'is_registered' => true,
        ]);

        $pppoeVal = TestCredentials::value('pppoe-log');
        $wifiVal = TestCredentials::value('wifi-log');

        $service = OnuService::create([
            'onu_id' => $onu->id,
            'service_id' => 1,
            'wan_mode' => 'pppoe',
            'vlan_id' => 200,
            'pppoe_username' => 'userlog01',
            'pppoe_password' => $pppoeVal,
            'wifi_config' => ['enabled' => true, 'ssid' => 'SSID1', 'password' => $wifiVal],
        ]);

        $capturedContexts = [];
        Log::shouldReceive('warning')
            ->atLeast()->once()
            ->withArgs(function ($message, $context = []) use (&$capturedContexts) {
                $capturedContexts[] = json_encode($context);

                return true;
            });

        (new OnuConfigurationService())->applyConfiguration($service);

        $allLogged = implode("\n", $capturedContexts);
        $this->assertStringNotContainsString($pppoeVal, $allLogged);
        $this->assertStringNotContainsString($wifiVal, $allLogged);
    }

    public function test_readonly_operator_cannot_see_snmp_community_or_pppoe_password_in_ui(): void
    {
        Permission::firstOrCreate(['name' => 'view-olt', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view-mikrotik', 'guard_name' => 'web']);
        $operatorRole = Role::firstOrCreate(['name' => 'operator', 'guard_name' => 'web']);
        $operatorRole->givePermissionTo(['view-olt', 'view-mikrotik']);

        $operator = User::factory()->create(['role' => 'operator']);
        $operator->assignRole($operatorRole);

        $commVal = TestCredentials::value('ro-comm');
        $olt = Olt::create([
            'kode_olt' => 'OLT-RO-1',
            'nama' => 'OLT ReadOnly Check',
            'ip_address' => '10.50.0.3',
            'port' => 161,
            'snmp_community' => $commVal,
            'connection_type' => 'snmp',
        ]);

        $mockMonitoring = Mockery::mock(OltMonitoringService::class);
        $mockMonitoring->shouldReceive('getCachedData')->andReturn(['success' => true]);
        $this->app->instance(OltMonitoringService::class, $mockMonitoring);

        $oltResponse = $this->actingAs($operator)->get(route('olts.show', $olt));
        $oltResponse->assertOk();
        $oltResponse->assertDontSee($commVal);

        $router = Mikrotik::create([
            'nama' => 'MikroTik RO',
            'ip_address' => '10.50.0.4',
            'port' => 8728,
            'username' => 'admin',
            'password' => TestCredentials::value('mt-ro'),
        ]);
        $unmappedVal = TestCredentials::value('unmapped-pppoe');
        MikrotikPppoeUser::create([
            'mikrotik_id' => $router->id,
            'username' => 'unmapped01',
            'password' => $unmappedVal,
            'profile' => '10Mbps',
            'status' => 'enabled',
            'is_active' => false,
        ]);

        $mikrotikResponse = $this->actingAs($operator)->get(route('mikrotik.unmapped', $router));
        $mikrotikResponse->assertOk();
        $mikrotikResponse->assertDontSee($unmappedVal);
    }

    public function test_sync_pppoe_preserves_last_seen_when_user_goes_offline(): void
    {
        FakeRouterOsStream::register();
        FakeRouterOsStream::reset();

        $router = Mikrotik::create([
            'nama' => 'Router LastSeen',
            'ip_address' => '10.50.0.5',
            'port' => 8728,
            'username' => 'admin',
            'password' => TestCredentials::value('lastseen'),
        ]);

        $previousSeen = Carbon::create(2026, 12, 10, 14, 30, 0);
        MikrotikPppoeUser::create([
            'mikrotik_id' => $router->id,
            'username' => 'alice',
            'profile' => '10Mbps',
            'status' => 'enabled',
            'is_active' => true,
            'last_seen' => $previousSeen,
        ]);

        // Now alice is offline (secrets still has alice, actives is empty)
        FakeRouterOsStream::configureRouter('10.50.0.5', [
            'secrets' => [
                ['.id' => '*1', 'name' => 'alice', 'profile' => '10Mbps', 'disabled' => 'false'],
            ],
            'actives' => [],
            'profiles' => [],
        ]);

        $service = new class extends MikrotikService {
            protected function openSocket(Mikrotik $router, int $timeout = 5)
            {
                return @fopen(FakeRouterOsStream::SCHEME . '://' . $router->ip_address, 'r+');
            }
        };

        $service->syncPppoeUsers($router);

        $record = MikrotikPppoeUser::where('mikrotik_id', $router->id)
            ->where('username', 'alice')
            ->firstOrFail();

        $this->assertFalse($record->is_active);
        $this->assertNotNull($record->last_seen, 'last_seen tidak boleh ditimpa menjadi null saat user offline');
        $this->assertSame($previousSeen->toDateTimeString(), $record->last_seen->toDateTimeString());
    }
}
