<?php

namespace Tests\Feature;

use App\Models\Mikrotik;
use App\Models\User;
use App\Services\MikrotikService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class MikrotikBug3SslSupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_mikrotiks_table_has_per_router_ssl_columns_and_controller_persists_them(): void
    {
        $this->assertTrue(Schema::hasColumn('mikrotiks', 'use_ssl'), 'Kolom use_ssl harus ada di tabel mikrotiks');
        $this->assertTrue(Schema::hasColumn('mikrotiks', 'ssl_verify'), 'Kolom ssl_verify harus ada di tabel mikrotiks');

        Permission::firstOrCreate(['name' => 'manage-mikrotik', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->givePermissionTo('manage-mikrotik');

        $admin = User::factory()->create(['role' => 'admin']);
        $admin->assignRole($role);

        $response = $this->actingAs($admin)->post(route('mikrotiks.store'), [
            'nama' => 'Router SSL',
            'ip_address' => '10.99.0.1',
            'port' => 8729,
            'username' => 'apiadmin',
            'password' => TestCredentials::value('ssl-store'),
            'use_ssl' => '1',
            'ssl_verify' => '0',
        ]);

        $response->assertRedirect();
        $router = Mikrotik::where('nama', 'Router SSL')->firstOrFail();
        $this->assertTrue((bool) $router->use_ssl);
        $this->assertFalse((bool) $router->ssl_verify);
        $this->assertSame(8729, $router->port);
    }

    public function test_mikrotik_service_supports_tls_port_8729_and_respects_ssl_verify_setting(): void
    {
        if (!extension_loaded('openssl')) {
            $this->markTestSkipped('OpenSSL extension required');
        }

        // Generate ephemeral self-signed certificate in system temp dir (with explicit config for Windows)
        $cnfFile = tempnam(sys_get_temp_dir(), 'mikrotik_ossl_');
        file_put_contents($cnfFile, "[req]\ndistinguished_name = req_dn\nprompt = no\n[req_dn]\nCN = 127.0.0.1\n");
        $osslConfig = ['config' => $cnfFile, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $privKey = openssl_pkey_new($osslConfig);
        $csr = openssl_csr_new(['commonName' => '127.0.0.1'], $privKey, $osslConfig);
        $cert = openssl_csr_sign($csr, null, $privKey, 1, $osslConfig);
        openssl_x509_export($cert, $certPem);
        openssl_pkey_export($privKey, $keyPem, null, $osslConfig);
        @unlink($cnfFile);

        $pemFile = tempnam(sys_get_temp_dir(), 'mikrotik_test_cert_');
        file_put_contents($pemFile, $certPem . "\n" . $keyPem);

        // Start tiny loopback TLS RouterOS server in child PHP process
        $serverScript = <<<'PHP'
$pem = $argv[1];
$portFile = $argv[2];
$ctx = stream_context_create([
    'ssl' => [
        'local_cert' => $pem,
        'allow_self_signed' => true,
        'verify_peer' => false,
    ],
]);
$server = stream_socket_server('ssl://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $ctx);
if (!$server) { exit(2); }
$addr = stream_socket_get_name($server, false);
file_put_contents($portFile, explode(':', $addr)[1]);
$deadline = time() + 15;
$handled = 0;
while (time() < $deadline && $handled < 10) {
    $client = @stream_socket_accept($server, 2);
    if (!$client) { continue; }
    $handled++;
    stream_set_timeout($client, 5);
    $buf = '';
    while (!feof($client)) {
        $chunk = @fread($client, 4096);
        if ($chunk === false) { break; }
        if ($chunk === '') {
            $meta = stream_get_meta_data($client);
            if ($meta['timed_out'] || $meta['eof']) { break; }
            usleep(5000);
            continue;
        }
        $buf .= $chunk;
        if (str_contains($buf, '/login')) {
            // Reply !done cleanly and flush before closing socket
            fwrite($client, chr(5) . '!done' . chr(0));
            fflush($client);
            usleep(50000);
            $buf = '';
            break;
        }
    }
    @fclose($client);
}
@fclose($server);
PHP;

        $scriptFile = tempnam(sys_get_temp_dir(), 'mikrotik_tls_srv_');
        $portFile = tempnam(sys_get_temp_dir(), 'mikrotik_tls_port_');
        unlink($portFile);
        file_put_contents($scriptFile, "<?php\n" . $serverScript);

        $proc = proc_open(
            [PHP_BINARY, $scriptFile, $pemFile, $portFile],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );

        try {
            $port = null;
            for ($i = 0; $i < 40; $i++) {
                if (file_exists($portFile) && ($val = trim((string) file_get_contents($portFile))) !== '') {
                    $port = (int) $val;
                    break;
                }
                usleep(50000);
            }
            $this->assertNotNull($port, 'Loopback TLS test server gagal start');

            // 1) With ssl_verify = true, self-signed cert MUST fail verification
            $strictRouter = Mikrotik::create([
                'nama' => 'TLS Strict',
                'ip_address' => '127.0.0.1',
                'port' => $port,
                'username' => 'admin',
                'password' => TestCredentials::value('tls'),
                'use_ssl' => true,
                'ssl_verify' => true,
            ]);

            $strictFailed = false;
            try {
                (new MikrotikService())->connect($strictRouter);
            } catch (\Throwable $e) {
                $strictFailed = true;
            }
            $this->assertTrue($strictFailed, 'Koneksi TLS ke sertifikat self-signed harus gagal saat ssl_verify=true');

            // 2) With ssl_verify = false, TLS handshake + /login MUST succeed
            $insecureRouter = Mikrotik::create([
                'nama' => 'TLS SelfSigned Allowed',
                'ip_address' => '127.0.0.1',
                'port' => $port,
                'username' => 'admin',
                'password' => TestCredentials::value('tls'),
                'use_ssl' => true,
                'ssl_verify' => false,
            ]);

            $service = new MikrotikService();
            $service->connect($insecureRouter);
            $this->assertSame('online', $insecureRouter->fresh()->connection_status);
            $service->disconnect();
        } finally {
            if (is_resource($proc)) {
                proc_terminate($proc);
                proc_close($proc);
            }
            @unlink($pemFile);
            @unlink($scriptFile);
            @unlink($portFile);
        }
    }
}
