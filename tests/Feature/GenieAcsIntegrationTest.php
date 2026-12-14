<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\GenieAcsTaskLog;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\Paket;
use App\Models\Pelanggan;
use App\Models\User;
use App\Services\GenieAcs\GenieAcsRemoteService;
use App\Services\GenieAcs\GenieAcsSettingService;
use App\Services\GenieAcs\GenieAcsSyncService;
use App\Services\GenieAcs\MockGenieAcsClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class GenieAcsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        MockGenieAcsClient::resetMockState();
        config()->set('genieacs.mock_mode', true);
        config()->set('genieacs.enabled', true);
        config()->set('olt.write_enabled', false);
    }

    private function createUserWithPermissions(array $permissions): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create(['role' => 'admin']);
        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_hybrid_sync_merges_existing_olt_onu_and_creates_standalone_genieacs_onus_with_pppoe_autolink(): void
    {
        $olt = Olt::create([
            'kode_olt' => 'OLT-HYB-01',
            'nama' => 'OLT ZTE Hybrid Test',
            'vendor' => 'ZTE',
            'model' => 'C320',
            'ip_address' => '10.10.10.2',
            'port' => 161,
            'connection_type' => 'snmp',
            'snmp_community' => 'public',
            'status' => 'online',
            'is_active' => true,
        ]);

        // Existing ONU discovered from OLT (matches mock GenieACS serial ZTEGDM000201)
        $oltOnu = Onu::create([
            'olt_id' => $olt->id,
            'serial_number' => 'ZTEGDM000201',
            'source' => 'olt',
            'nama' => 'ONU OLT Existing',
            'status' => 'online',
            'card' => 1,
            'port' => 2,
            'onu_id' => 1,
            'rx_power' => -19.10,
            'olt_rx_power' => -20.50,
            'is_registered' => true,
            'is_active' => true,
        ]);

        $paket = Paket::create([
            'nama_paket' => 'Paket 20M',
            'harga' => 150000,
        ]);

        $pelanggan = Pelanggan::create([
            'nama' => 'Dewi Pelanggan ACS',
            'pppoe' => 'demo_dewi@pusat',
            'alamat' => 'Jl. Merdeka 1',
            'no_hp' => '081234567890',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_pembayaran' => 10,
            'status' => 'aktif',
        ]);

        $result = app(GenieAcsSyncService::class)->syncAll(null, true);

        $this->assertTrue($result['success']);
        $this->assertSame(3, $result['total']);
        $this->assertSame(1, $result['hybrid_merged']);
        $this->assertSame(1, $result['auto_linked_customers']);

        // Existing OLT ONU became hybrid while preserving OLT fiber fields
        $oltOnu->refresh();
        $this->assertSame('hybrid', $oltOnu->source);
        $this->assertSame($olt->id, $oltOnu->olt_id);
        $this->assertSame(1, $oltOnu->card);
        $this->assertSame(2, $oltOnu->port);
        $this->assertSame('00259E-F670L-ZTEGDM000201', $oltOnu->genieacs_device_id);
        $this->assertSame('ANDRINET-AGUS-2.4G', $oltOnu->acs_ssid_24);

        // Standalone GenieACS ONU created with olt_id=null and auto-linked to Dewi via PPPoE
        $huaweiOnu = Onu::where('serial_number', 'HWTC48575443')->first();
        $this->assertNotNull($huaweiOnu);
        $this->assertNull($huaweiOnu->olt_id);
        $this->assertSame('genieacs', $huaweiOnu->source);
        $this->assertSame($pelanggan->id, $huaweiOnu->pelanggan_id);
        $this->assertSame('WIFI-RUMAH-DEWI', $huaweiOnu->acs_ssid_24);
        $this->assertSame(2, $huaweiOnu->acs_connected_hosts_count);
    }

    public function test_remote_wifi_update_redacts_password_from_task_logs_and_audit_trail(): void
    {
        $user = $this->createUserWithPermissions(['view-onu', 'remote-onu']);
        app(GenieAcsSyncService::class)->syncAll(null, true);
        $onu = Onu::where('serial_number', 'ZTEGDM000201')->firstOrFail();

        $wifiPass = TestCredentials::value('wifi-acs');

        $response = $this->actingAs($user)->post(route('onus.genieacs.wifi', $onu), [
            'wlan_index' => 1,
            'ssid' => 'ANDRINET-BARU-24G',
            'password' => $wifiPass,
            'enabled' => '1',
        ]);

        $response->assertRedirect(route('onus.show', $onu) . '#wifi');
        $response->assertSessionHas('success');

        $onu->refresh();
        $this->assertSame('ANDRINET-BARU-24G', $onu->acs_ssid_24);

        $taskLog = GenieAcsTaskLog::where('onu_id', $onu->id)->where('task_type', 'update_wifi')->first();
        $this->assertNotNull($taskLog);
        $this->assertSame('executed', $taskLog->status);
        $this->assertSame('[REDACTED]', $taskLog->payload_redacted['password'] ?? null);
        $this->assertStringNotContainsString($wifiPass, json_encode($taskLog->toArray()));

        $audit = AuditTrail::where('event', 'genieacs_update_wifi')->latest()->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($wifiPass, json_encode($audit->toArray()));
    }

    public function test_remote_actions_enforce_spatie_permission_and_flexible_pppoe_write_toggle(): void
    {
        app(GenieAcsSyncService::class)->syncAll(null, true);
        $onu = Onu::where('serial_number', 'ZTEGDM000201')->firstOrFail();

        // User without remote-onu permission is rejected with 403
        $viewer = $this->createUserWithPermissions(['view-onu']);
        $this->actingAs($viewer)
            ->post(route('onus.genieacs.reboot', $onu))
            ->assertForbidden();

        // User with remote-onu permission: PPPoE write blocked by default (allow_pppoe_write=false)
        $pppoePass = TestCredentials::value('pppoe-acs');
        $operator = $this->createUserWithPermissions(['view-onu', 'remote-onu']);
        $this->actingAs($operator)
            ->post(route('onus.genieacs.pppoe', $onu), [
                'pppoe_username' => 'baru@pusat',
                'pppoe_password' => $pppoePass,
            ])
            ->assertSessionHas('error');

        // Enable allow_pppoe_write via GenieAcsSettingService -> now succeeds and redacts password
        app(GenieAcsSettingService::class)->save([
            'is_enabled' => true,
            'auto_sync_enabled' => false,
            'sync_interval_minutes' => 15,
            'auto_link_by_pppoe' => true,
            'use_connection_request' => true,
            'online_threshold_minutes' => 15,
            'allow_pppoe_write' => true,
            'default_wlan_24_index' => 1,
            'default_wlan_5_index' => 5,
        ]);

        $this->actingAs($operator)
            ->post(route('onus.genieacs.pppoe', $onu), [
                'pppoe_username' => 'baru@pusat',
                'pppoe_password' => $pppoePass,
            ])
            ->assertSessionHas('success');

        $pppoeLog = GenieAcsTaskLog::where('task_type', 'update_pppoe')->latest()->first();
        $this->assertNotNull($pppoeLog);
        $this->assertSame('executed', $pppoeLog->status);
        $this->assertStringNotContainsString($pppoePass, json_encode($pppoeLog->toArray()));
    }

    public function test_live_http_client_handles_202_queued_task_with_bearer_auth(): void
    {
        $nbiToken = TestCredentials::value('nbi-bearer');
        config()->set('genieacs.mock_mode', false);
        config()->set('genieacs.enabled', true);
        config()->set('genieacs.nbi_url', 'https://acs-api.example.test');
        config()->set('genieacs.auth.type', 'bearer');
        config()->set('genieacs.auth.token', $nbiToken);

        Http::fake([
            'https://acs-api.example.test/devices/*/tasks*' => Http::response([
                '_id' => 'task-202-queued',
                'name' => 'reboot',
            ], 202),
        ]);

        $onu = Onu::create([
            'olt_id' => null,
            'serial_number' => 'ZTEGLIVE0001',
            'genieacs_device_id' => '00259E-F670L-ZTEGLIVE0001',
            'source' => 'genieacs',
            'status' => 'online',
            'is_active' => true,
            'is_registered' => true,
        ]);

        $result = app(GenieAcsRemoteService::class)->reboot($onu);

        $this->assertTrue($result['success']);
        $this->assertSame('queued', $result['status']);
        $this->assertSame('task-202-queued', $result['task_id']);

        Http::assertSent(function ($request) use ($nbiToken) {
            return str_contains($request->url(), '/devices/00259E-F670L-ZTEGLIVE0001/tasks?connection_request')
                && $request->hasHeader('Authorization', 'Bearer ' . $nbiToken)
                && ($request['name'] ?? null) === 'reboot';
        });
    }

    public function test_standalone_genieacs_onu_pages_and_sidebar_hide_vlan_speed_when_olt_write_disabled(): void
    {
        $user = $this->createUserWithPermissions([
            'view-olt',
            'view-onu',
            'manage-onu',
            'view-vlan',
            'view-speed-profile',
            'view-genieacs',
            'manage-genieacs',
            'remote-onu',
            'manage-company-profile',
        ]);

        app(GenieAcsSyncService::class)->syncAll(null, true);
        $standalone = Onu::where('serial_number', 'HWTC48575443')->firstOrFail();

        // All ONUs page renders standalone GenieACS ONU and hides VLAN/Speed sidebar links when OLT_WRITE_ENABLED=false
        $indexResponse = $this->actingAs($user)->get(route('onus.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('HWTC48575443');
        $indexResponse->assertSee('Sync GenieACS');
        $indexResponse->assertDontSee('VLAN Database');
        $indexResponse->assertDontSee('Speed Profiles');

        // ONU Detail page renders cleanly for olt_id=null with live WiFi & hosts from GenieACS
        $showResponse = $this->actingAs($user)->get(route('onus.show', $standalone));
        $showResponse->assertOk();
        $showResponse->assertSee('WIFI-RUMAH-DEWI');
        $showResponse->assertSee('OPPO-A78');
        $showResponse->assertSee('Summon / Refresh ACS');

        // Settings page shows GenieACS tab & test connection works
        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Pengaturan Integrasi Remote ONT & WiFi', false);

        $this->actingAs($user)
            ->post(route('settings.genieacs.test'))
            ->assertRedirect(route('settings.index') . '#genieacs')
            ->assertSessionHas('success');
    }

    public function test_genieacs_doctor_and_sync_artisan_commands(): void
    {
        $this->artisan('genieacs:doctor')->assertExitCode(0);
        $this->artisan('genieacs:sync', ['--force' => true])->assertExitCode(0);

        $this->assertGreaterThanOrEqual(3, Onu::whereNotNull('genieacs_device_id')->count());
    }
}
