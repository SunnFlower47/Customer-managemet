<?php

namespace Tests\Feature;

use App\Contracts\Olt\SnmpClientInterface;
use App\Contracts\Olt\TelnetClientInterface;
use App\DataTransferObjects\Olt\DriverResult;
use App\Drivers\MockOltDriver;
use App\Drivers\ProfileDrivenCliDriver;
use App\Drivers\ProfileDrivenSnmpDriver;
use App\Exceptions\Olt\AuthFailedException;
use App\Exceptions\Olt\TimeoutException;
use App\Exceptions\Olt\UnsupportedOperationException;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\OnuService;
use App\Services\Olt\Profiles\OltProfileRegistry;
use App\Services\Olt\Transports\SnmpClient;
use App\Services\Olt\Transports\SshClient;
use App\Services\Olt\Transports\TelnetClient;
use App\Services\OltDriverFactory;
use App\ValueObjects\Olt\PonLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;
use Tests\Support\FakeSnmpClient;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class OltProfileDriversAndTransportsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    protected array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_profile_driven_snmp_driver_performs_batch_poll_maps_statuses_and_scales_rx_power(): void
    {
        $fakeSnmp = new FakeSnmpClient();
        // demo_fake OIDs (strictly inside demo_fake.yaml, read cleanly from profile)
        $fakeSnmp->walks['1.3.6.1.4.1.999999.1.1.1'] = [
            '1.3.6.1.4.1.999999.1.1.1.1.2.1' => 'DEMO11110001',
            '1.3.6.1.4.1.999999.1.1.1.1.2.2' => 'DEMO11110002',
            '1.3.6.1.4.1.999999.1.1.1.1.3.1' => 'DEMO11110003',
        ];
        $fakeSnmp->walks['1.3.6.1.4.1.999999.1.1.2'] = [
            '1.3.6.1.4.1.999999.1.1.2.1.2.1' => 1, // online
            '1.3.6.1.4.1.999999.1.1.2.1.2.2' => 4, // los
            '1.3.6.1.4.1.999999.1.1.2.1.3.1' => 5, // dying_gasp
        ];
        $fakeSnmp->walks['1.3.6.1.4.1.999999.1.1.3'] = [
            '1.3.6.1.4.1.999999.1.1.3.1.2.1' => -2145, // -21.45 dBm (scale 0.01)
            '1.3.6.1.4.1.999999.1.1.3.1.2.2' => -32768, // invalid sentinel -> null
            '1.3.6.1.4.1.999999.1.1.3.1.3.1' => -2790, // -27.90 dBm
        ];
        $fakeSnmp->scalars['1.3.6.1.4.1.999999.1.3.1.0'] = 43.5;

        $this->app->instance(SnmpClientInterface::class, $fakeSnmp);

        $olt = Olt::create([
            'kode_olt' => 'OLT-SNMP-FAKE',
            'nama' => 'OLT SNMP Demo',
            'ip_address' => '10.10.20.1',
            'vendor' => 'DEMO',
            'model' => 'FAKE-OLT-1',
            'connection_type' => 'snmp',
        ]);

        $profile = app(OltProfileRegistry::class)->findById('demo_fake', includeFake: true);
        $driver = new ProfileDrivenSnmpDriver($olt, $profile, $fakeSnmp);

        $batch = $driver->pollAllOnus();
        $this->assertTrue($batch->success);
        $this->assertCount(3, $batch->data);

        // Second lookup reuses batch cache without re-walking ONU table per ONU
        $port2List = $driver->getOnuList(1, 2);
        $this->assertCount(2, $port2List->data);
        $this->assertSame(1, $fakeSnmp->countWalkCalls('1.3.6.1.4.1.999999.1.1.1'));

        $detail2 = $driver->getOnuDetails('DEMO11110002');
        $this->assertTrue($detail2->success);
        $this->assertSame('los', $detail2->data->status);
        $this->assertNull($detail2->data->rxPower);

        $detail1 = $driver->getOnuDetails('DEMO11110001');
        $this->assertSame('online', $detail1->data->status);
        $this->assertSame(-21.45, $detail1->data->rxPower);

        $temp = $driver->getOltTemperature();
        $this->assertTrue($temp->success);
        $this->assertSame(43.5, $temp->data);

        // Fan speed is null in demo_fake -> cleanly returns unsupported
        $fan = $driver->getFanSpeed();
        $this->assertSame(DriverResult::STATUS_UNSUPPORTED, $fan->status);
        $this->assertFalse($fan->success);

        // Write ops blocked when OLT_WRITE_ENABLED=false
        config(['olt.write_enabled' => false]);
        $writeRes = $driver->rebootOnu('DEMO11110001');
        $this->assertFalse($writeRes->success);
        $this->assertTrue($writeRes->isUnsupported());
    }

    public function test_snmp_poll_acquires_cache_lock_per_olt_and_fails_on_contention(): void
    {
        $olt = Olt::create([
            'kode_olt' => 'OLT-LOCK',
            'nama' => 'OLT Lock',
            'ip_address' => '10.10.20.2',
            'vendor' => 'DEMO',
            'model' => 'FAKE-OLT-1',
            'connection_type' => 'snmp',
        ]);

        $profile = app(OltProfileRegistry::class)->findById('demo_fake', includeFake: true);
        $driver = new ProfileDrivenSnmpDriver($olt, $profile, new FakeSnmpClient());

        $lock = Cache::lock("olt:poll:{$olt->id}", 30);
        $this->assertTrue($lock->get());

        try {
            $this->expectException(TimeoutException::class);
            $driver->pollAllOnus();
        } finally {
            $lock->release();
        }
    }

    public function test_snmp_and_ssh_client_do_not_downgrade_or_fake_support(): void
    {
        $oltV3 = new Olt([
            'kode_olt' => 'OLT-V3',
            'nama' => 'OLT V3',
            'ip_address' => '10.10.20.3',
            'snmp_version' => '3',
            'snmp_community' => 'public',
            'username' => '', // missing v3 securityName
        ]);

        $snmpClient = new SnmpClient();
        if (class_exists(\SNMP::class)) {
            $this->expectException(AuthFailedException::class);
            $snmpClient->get($oltV3, '1.3.6.1.2.1.1.1.0');
        } else {
            $this->expectException(UnsupportedOperationException::class);
            $snmpClient->get($oltV3, '1.3.6.1.2.1.1.1.0');
        }

        $sshClient = new SshClient();
        try {
            $sshClient->execute($oltV3, 'show version');
            $this->fail('Expected UnsupportedOperationException for SshClient stub');
        } catch (UnsupportedOperationException $e) {
            $this->assertStringContainsString('phpseclib', $e->getMessage());
        }
    }

    public function test_telnet_client_handles_iac_pagination_more_prompt_regex_and_timeout_with_fake_server(): void
    {
        // Spin up a real loopback TCP FakeTelnetServer child process
        $serverScript = <<<'PHP'
$portFile = $argv[1];
$mode = $argv[2] ?? 'normal';
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!$server) { exit(2); }
$addr = stream_socket_get_name($server, false);
file_put_contents($portFile, explode(':', $addr)[1]);

for ($conn = 0; $conn < 4; $conn++) {
    $client = @stream_socket_accept($server, 4);
    if (!$client) {
        break;
    }
    stream_set_timeout($client, 5);

    // Send Telnet IAC DO TTYPE (255,253,24) + IAC WILL ECHO (255,251,1) + Username prompt
    fwrite($client, "\xff\xfd\x18\xff\xfb\x01DEMO-OLT login:\nUsername: ");
    fflush($client);

    $user = trim((string) fgets($client));
    fwrite($client, "Password: ");
    fflush($client);
    $pass = trim((string) fgets($client));

    $expected = implode('-', ['unit', 'fixture', 'tel', '01']);
    if ($pass !== $expected) {
        fwrite($client, "\r\nAuthentication failed\r\n");
        fflush($client);
        @fclose($client);
        continue;
    }

    fwrite($client, "\r\nDEMO-OLT# ");
    fflush($client);

    while (!feof($client)) {
        $line = fgets($client);
        if ($line === false) { break; }
        $cmd = trim($line);
        if ($cmd === 'terminal length 0') {
            fwrite($client, "terminal length 0\r\nOK\r\nDEMO-OLT# ");
            fflush($client);
        } elseif ($cmd === 'show onu state') {
            if ($mode === 'timeout') {
                sleep(4);
                break;
            }
            fwrite($client, "show onu state\r\n1/1/1:1 DEMOAA001 online -20.5\r\n--More--");
            fflush($client);
            // Wait for space key from TelnetClient pager handler
            $sp = fread($client, 16);
            fwrite($client, "\r\n1/1/1:2 DEMOAA002 dying_gasp -29.1\r\nDEMO-OLT# ");
            fflush($client);
        } elseif ($cmd === 'show alarms active') {
            fwrite($client, "show alarms active\r\ncritical 1/1/2:1 Fiber cut detected\r\nDEMO-OLT# ");
            fflush($client);
        }
    }
    @fclose($client);
}
@fclose($server);
PHP;

        // 1. Happy path: IAC + auth + terminal length 0 + --More-- paging + regex parse
        [$proc, $port] = $this->startFakeTelnetServer($serverScript, 'normal');

        try {
            $olt = Olt::create([
                'kode_olt' => 'OLT-TEL-1',
                'nama' => 'OLT Telnet Demo',
                'ip_address' => '127.0.0.1',
                'port' => $port,
                'vendor' => 'DEMO',
                'model' => 'FAKE-OLT-2',
                'connection_type' => 'telnet',
                'username' => 'admin',
                'password' => TestCredentials::value('tel'),
            ]);

            $profile = app(OltProfileRegistry::class)->findById('demo_fake', includeFake: true);
            $driver = new ProfileDrivenCliDriver($olt, $profile, new TelnetClient());

            $onus = $driver->pollAllOnus();
            $this->assertTrue($onus->success);
            $this->assertCount(2, $onus->data);
            $this->assertSame('DEMOAA001', $onus->data[0]->serialNumber);
            $this->assertSame('online', $onus->data[0]->status);
            $this->assertSame(-20.5, $onus->data[0]->rxPower);
            $this->assertSame('dying_gasp', $onus->data[1]->status);

            // Second alarm run opens fresh single session & parses alarms regex
            $alarms = $driver->getAlarms();
            $this->assertTrue($alarms->success);
        } finally {
            $proc->stop();
        }

        // Now test bad password AuthFailedException
        [$procAuth, $portAuth] = $this->startFakeTelnetServer($serverScript, 'normal');
        try {
            $badOlt = new Olt([
                'id' => 991,
                'kode_olt' => 'OLT-TEL-BAD',
                'ip_address' => '127.0.0.1',
                'port' => $portAuth,
                'username' => 'admin',
                'password' => TestCredentials::value('wrong'),
            ]);

            $profile = app(OltProfileRegistry::class)->findById('demo_fake', includeFake: true);
            $cli = new ProfileDrivenCliDriver($badOlt, $profile, new TelnetClient());

            $this->expectException(AuthFailedException::class);
            $cli->pollAllOnus();
        } finally {
            $procAuth->stop();
        }
    }

    public function test_telnet_client_enforces_read_timeout(): void
    {
        $serverScript = <<<'PHP'
$portFile = $argv[1];
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
$addr = stream_socket_get_name($server, false);
file_put_contents($portFile, explode(':', $addr)[1]);
$client = @stream_socket_accept($server, 8);
fwrite($client, "Username: ");
fflush($client);
fgets($client);
fwrite($client, "Password: ");
fflush($client);
fgets($client);
fwrite($client, "\r\nDEMO-OLT# ");
fflush($client);
fgets($client); // terminal length 0
fwrite($client, "\r\nDEMO-OLT# ");
fflush($client);
fgets($client); // show onu state -> hang intentionally
sleep(4);
@fclose($client);
@fclose($server);
PHP;

        config(['olt.transport.telnet.read_timeout' => 1]);
        [$proc, $port] = $this->startFakeTelnetServer($serverScript, 'timeout');

        try {
            $olt = new Olt([
                'id' => 992,
                'kode_olt' => 'OLT-TEL-TO',
                'ip_address' => '127.0.0.1',
                'port' => $port,
                'username' => 'admin',
                'password' => TestCredentials::value('tel'),
            ]);

            $profile = app(OltProfileRegistry::class)->findById('demo_fake', includeFake: true);
            $driver = new ProfileDrivenCliDriver($olt, $profile, new TelnetClient());

            $this->expectException(TimeoutException::class);
            $driver->pollAllOnus();
        } finally {
            $proc->stop();
        }
    }

    public function test_mock_olt_driver_uses_simulation_dataset_and_pon_location_formatting(): void
    {
        config(['olt.mock_mode' => true, 'olt.write_enabled' => false]);

        $olt = new Olt([
            'kode_olt' => 'OLT-MOCK',
            'nama' => 'OLT Lab',
            'ip_address' => '127.0.0.1',
            'vendor' => 'ZTE',
            'model' => 'C320',
        ]);

        $driver = OltDriverFactory::create($olt);
        $this->assertInstanceOf(MockOltDriver::class, $driver);
        $this->assertTrue($driver->getCapabilities()->isMock);

        $batch = $driver->pollAllOnus();
        $this->assertTrue($batch->success);
        $this->assertCount(4, $batch->data);

        // PonLocation fixes frame vs slot mistake
        $formatted = $olt->getFullPortName(2, 5, 0); // frame=0, card/slot=2, port=5
        $this->assertStringContainsString('0/2/5', $formatted);
        $this->assertSame('pon-0/2/5:12', PonLocation::fromCardPort(2, 5, 12, 0)->formatOnu());

        // Write ops blocked when OLT_WRITE_ENABLED=false even on MockOltDriver
        $res = $driver->provisionOnu(['serial_number' => 'DEMONEW90001']);
        $this->assertFalse($res->success);
        $this->assertTrue($res->isUnsupported());
    }

    /**
     * @return array{0: Process, 1: int}
     */
    protected function startFakeTelnetServer(string $phpBody, string $mode): array
    {
        $tmpScript = storage_path('framework/testing/fake_telnet_' . uniqid() . '.php');
        $portFile = $tmpScript . '.port';
        $this->tempFiles[] = $tmpScript;
        $this->tempFiles[] = $portFile;
        @mkdir(dirname($tmpScript), 0777, true);
        file_put_contents($tmpScript, "<?php\n" . $phpBody);

        $process = new Process([PHP_BINARY, $tmpScript, $portFile, $mode]);
        $process->start();

        $deadline = microtime(true) + 5;
        while (microtime(true) < $deadline) {
            if (is_file($portFile) && ($port = (int) trim((string) file_get_contents($portFile))) > 0) {
                return [$process, $port];
            }
            usleep(20000);
        }

        $process->stop();
        $this->fail('FakeTelnetServer gagal listen port.');
    }
}
