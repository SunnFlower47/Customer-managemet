<?php

namespace Tests\Feature;

use App\Drivers\ZteC320Driver;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\OnuService;
use App\Models\User;
use App\Services\OltDriverFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class OltBug5CliInjectionTest extends TestCase
{
    use RefreshDatabase;

    private function createOlt(string $connectionType = 'telnet'): Olt
    {
        return Olt::create([
            'kode_olt' => 'OLT-CLI-' . uniqid(),
            'nama' => 'OLT ZTE C320',
            'ip_address' => '10.40.0.1',
            'port' => 23,
            'vendor' => 'ZTE',
            'model' => 'C320',
            'connection_type' => $connectionType,
            'username' => 'zte',
            'password' => TestCredentials::value('cli-olt'),
        ]);
    }

    private function actingAsOnuAdmin(): User
    {
        Permission::firstOrCreate(['name' => 'manage-onu', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'reboot-onu', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->givePermissionTo(['manage-onu', 'reboot-onu']);

        $user = User::factory()->create(['role' => 'admin']);
        $user->assignRole($role);

        return $user;
    }

    public function test_controllers_reject_crlf_control_chars_and_shell_metacharacters_in_cli_inputs(): void
    {
        Queue::fake();
        $admin = $this->actingAsOnuAdmin();
        $olt = $this->createOlt('snmp');

        $onu = Onu::create([
            'olt_id' => $olt->id,
            'serial_number' => 'ZTEGC1112223',
            'card' => 1,
            'port' => 1,
            'onu_id' => 1,
            'is_registered' => true,
        ]);

        // 1) OnuServiceController::store must reject newline injection in pppoe_username / pppoe_password
        $res1 = $this->actingAs($admin)->post(route('onus.services.store', $onu), [
            'service_id' => 1,
            'wan_mode' => 'pppoe',
            'vlan_id_manual' => 100,
            'pppoe_username' => "user1\nreload",
            'pppoe_password' => TestCredentials::value('inj-1') . "\r\nno onu 1",
        ]);
        $res1->assertSessionHasErrors(['pppoe_username', 'pppoe_password']);

        // 2) OnuServiceController::store must reject injection in static_subnet
        $res2 = $this->actingAs($admin)->post(route('onus.services.store', $onu), [
            'service_id' => 2,
            'wan_mode' => 'static',
            'vlan_id_manual' => 100,
            'static_ip' => '192.168.10.2',
            'static_gateway' => '192.168.10.1',
            'static_subnet' => "255.255.255.0\nreload",
        ]);
        $res2->assertSessionHasErrors(['static_subnet']);

        // 3) OnuRegisterController::store must reject injection in serial_number & ont_type
        $res3 = $this->actingAs($admin)->post(route('onus.register.store'), [
            'olt_id' => $olt->id,
            'serial_number' => "ZTEGC9999\nreload",
            'ont_type' => "ZTE-F660\nexit",
            'card' => 1,
            'port' => 1,
            'vlan_id_manual' => 100,
            'wan_mode' => 'pppoe',
            'pppoe_username' => "bad user;rm",
            'pppoe_password' => TestCredentials::value('inj-2') . "\x00tail",
        ]);
        $res3->assertSessionHasErrors(['serial_number', 'ont_type', 'pppoe_username', 'pppoe_password']);

        // 4) OnuController::changeSerialNumber must reject injection
        $res4 = $this->actingAs($admin)->post(route('onus.change-serial', $onu), [
            'new_serial_number' => "ZTEGC0001\nreboot",
        ]);
        $res4->assertSessionHasErrors(['new_serial_number']);
    }

    public function test_driver_layer_blocks_cli_injection_even_if_bypassing_controller(): void
    {
        $olt = $this->createOlt('telnet');
        $onu = new Onu([
            'olt_id' => $olt->id,
            'serial_number' => 'ZTEGC1112223',
            'card' => 1,
            'port' => 1,
            'onu_id' => 1,
        ]);
        $service = new OnuService([
            'onu_id' => 1,
            'service_id' => 1,
            'wan_mode' => 'pppoe',
            'vlan_id' => 100,
            'pppoe_username' => "alice\nno interface gpon-olt_1/1/1",
            'pppoe_password' => TestCredentials::value('drv-ok'),
        ]);

        $driver = new class($olt) extends ZteC320Driver {
            public array $executed = [];

            protected function connect(): bool
            {
                return true;
            }

            protected function findOnuBySerial(string $serialNumber): ?array
            {
                return ['card' => 1, 'port' => 1, 'onu_id' => 1];
            }

            protected function executeCommand(string $command): string
            {
                $this->executed[] = $command;

                return 'success';
            }
        };

        $result = $driver->configureService($onu, $service);
        $this->assertFalse($result['success'], 'Driver wajib menolak/gagal jika input mengandung karakter kontrol/newline');
        $this->assertEmpty($driver->executed, 'Perintah CLI berbahaya tidak boleh dikirim ke socket Telnet');
    }
}
