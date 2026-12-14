<?php

namespace Tests\Feature;

use App\Models\Olt;
use App\Models\User;
use App\Services\OltMonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class OltBug4DoubleEncryptionTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOltAdmin(): User
    {
        Permission::firstOrCreate(['name' => 'manage-olt', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->givePermissionTo('manage-olt');

        $admin = User::factory()->create(['role' => 'admin']);
        $admin->assignRole($role);

        $mockMonitoring = Mockery::mock(OltMonitoringService::class);
        $mockMonitoring->shouldReceive('monitor')->andReturn(['success' => true]);
        $this->app->instance(OltMonitoringService::class, $mockMonitoring);

        return $admin;
    }

    public function test_olt_store_and_update_encrypt_password_only_once(): void
    {
        $admin = $this->actingAsOltAdmin();

        $firstVal = TestCredentials::value('olt-1');
        $secondVal = TestCredentials::value('olt-2');

        $this->actingAs($admin)->post(route('olts.store'), [
            'kode_olt' => 'OLT-01',
            'nama' => 'OLT Pusat',
            'ip_address' => '10.30.0.1',
            'port' => 23,
            'vendor' => 'ZTE',
            'model' => 'C320',
            'connection_type' => 'telnet',
            'username' => 'zte',
            'password' => $firstVal,
        ])->assertRedirect();

        $olt = Olt::where('kode_olt', 'OLT-01')->firstOrFail();
        $this->assertSame($firstVal, $olt->decrypted_password, 'Password hasil OltController::store() tidak boleh double-encrypted');

        // Verify updating with a new password keeps single encryption
        $this->actingAs($admin)->put(route('olts.update', $olt), [
            'kode_olt' => 'OLT-01',
            'nama' => 'OLT Pusat',
            'ip_address' => '10.30.0.1',
            'port' => 23,
            'vendor' => 'ZTE',
            'model' => 'C320',
            'connection_type' => 'telnet',
            'username' => 'zte',
            'password' => $secondVal,
        ])->assertRedirect();

        $this->assertSame($secondVal, $olt->fresh()->decrypted_password);

        // Verify updating with blank password preserves existing password
        $this->actingAs($admin)->put(route('olts.update', $olt), [
            'kode_olt' => 'OLT-01',
            'nama' => 'OLT Pusat Updated',
            'ip_address' => '10.30.0.1',
            'port' => 23,
            'vendor' => 'ZTE',
            'model' => 'C320',
            'connection_type' => 'telnet',
            'username' => 'zte',
            'password' => '',
        ])->assertRedirect();

        $this->assertSame($secondVal, $olt->fresh()->decrypted_password);
    }

    public function test_repair_command_safely_fixes_double_encrypted_without_corrupting_single_or_plaintext(): void
    {
        $legacyDoubleVal = TestCredentials::value('legacy-dbl');
        $singleVal = TestCredentials::value('valid-sgl');
        $doubleEncrypted = Crypt::encryptString(Crypt::encryptString($legacyDoubleVal));
        $singleEncrypted = Crypt::encryptString($singleVal);
        $rawPlaintext = TestCredentials::value('raw-plain');

        $idDouble = DB::table('olts')->insertGetId([
            'kode_olt' => 'OLT-DBL',
            'nama' => 'Double Encrypted',
            'ip_address' => '10.30.1.1',
            'port' => 23,
            'connection_type' => 'telnet',
            'username' => 'zte',
            'password' => $doubleEncrypted,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $idSingle = DB::table('olts')->insertGetId([
            'kode_olt' => 'OLT-SGL',
            'nama' => 'Single Encrypted',
            'ip_address' => '10.30.1.2',
            'port' => 23,
            'connection_type' => 'telnet',
            'username' => 'zte',
            'password' => $singleEncrypted,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $idPlain = DB::table('olts')->insertGetId([
            'kode_olt' => 'OLT-PLN',
            'nama' => 'Plaintext Legacy',
            'ip_address' => '10.30.1.3',
            'port' => 23,
            'connection_type' => 'telnet',
            'username' => 'zte',
            'password' => $rawPlaintext,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Dry run must NOT modify DB
        $exitDry = Artisan::call('olt:fix-double-encrypted-passwords', ['--dry-run' => true]);
        $this->assertSame(0, $exitDry);
        $this->assertSame($doubleEncrypted, DB::table('olts')->where('id', $idDouble)->value('password'));

        // Live repair
        $exitLive = Artisan::call('olt:fix-double-encrypted-passwords');
        $this->assertSame(0, $exitLive);

        // Double encrypted row is now decryptable in 1 layer
        $this->assertSame($legacyDoubleVal, Olt::findOrFail($idDouble)->decrypted_password);

        // Single encrypted row was NOT re-written or corrupted
        $this->assertSame($singleEncrypted, DB::table('olts')->where('id', $idSingle)->value('password'));
        $this->assertSame($singleVal, Olt::findOrFail($idSingle)->decrypted_password);

        // Unreadable/plaintext row was NOT corrupted or overwritten
        $this->assertSame($rawPlaintext, DB::table('olts')->where('id', $idPlain)->value('password'));
    }
}
