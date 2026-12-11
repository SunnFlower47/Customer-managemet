<?php

namespace Tests\Feature;

use App\Contracts\Olt\SnmpClientInterface;
use App\Drivers\GenericSnmpDriver;
use App\Drivers\LegacyOltDriverAdapter;
use App\Drivers\ProfileDrivenCliDriver;
use App\Drivers\ProfileDrivenSnmpDriver;
use App\Exceptions\Olt\ProfileErrorException;
use App\Models\Olt;
use App\Services\Olt\Profiles\OltProfileRegistry;
use App\Services\Olt\Profiles\OltProfileValidator;
use App\Services\OltDriverFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeSnmpClient;
use Tests\TestCase;

class OltProfileRegistryAndValidatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_fake_profile_never_loads_in_production_environment(): void
    {
        $registry = new OltProfileRegistry();

        // Non-production allows fake profile when included
        $this->assertNotNull($registry->findById('demo_fake', includeFake: true));

        // Simulate production environment
        $this->app->detectEnvironment(fn () => 'production');
        try {
            $profiles = $registry->all(includeFake: true);
            $this->assertFalse($profiles->contains(fn ($p) => $p->id === 'demo_fake' || $p->isFake));

            $demoOlt = new Olt([
                'kode_olt' => 'OLT-PROD-FAKE',
                'nama' => 'OLT Prod Fake Check',
                'ip_address' => '10.20.30.50',
                'vendor' => 'DEMO',
                'model' => 'FAKE-OLT-1',
                'connection_type' => 'snmp',
            ]);
            config(['olt.load_fake_profiles' => true]);
            $this->assertNull($registry->resolve($demoOlt));
            $this->assertInstanceOf(GenericSnmpDriver::class, OltDriverFactory::create($demoOlt, [], false));

            $this->expectException(ProfileErrorException::class);
            $registry->findById('demo_fake', includeFake: true);
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_registry_resolves_by_vendor_model_and_auto_detect_probe_facts(): void
    {
        config([
            'olt.mock_mode' => false,
            'olt.load_fake_profiles' => true,
        ]);

        $oltByModel = new Olt([
            'kode_olt' => 'OLT-M1',
            'nama' => 'OLT Demo Model',
            'ip_address' => '10.20.30.1',
            'vendor' => 'DEMO',
            'model' => 'FAKE-OLT-1',
            'firmware_version' => 'v1.5',
            'connection_type' => 'snmp',
        ]);

        $driver = OltDriverFactory::create($oltByModel);
        $this->assertInstanceOf(ProfileDrivenSnmpDriver::class, $driver);
        $this->assertSame('demo_fake', $driver->getProfile()->id);

        // Telnet connection selects ProfileDrivenCliDriver
        $oltCli = new Olt([
            'kode_olt' => 'OLT-C1',
            'nama' => 'OLT Demo CLI',
            'ip_address' => '10.20.30.2',
            'vendor' => 'DEMO',
            'model' => 'FAKE-OLT-2',
            'connection_type' => 'telnet',
        ]);
        $this->assertInstanceOf(ProfileDrivenCliDriver::class, OltDriverFactory::create($oltCli));

        // Unknown vendor + auto-detect sysObjectID via SNMP resolves profile automatically
        $fakeSnmp = new FakeSnmpClient();
        $fakeSnmp->scalars['1.3.6.1.2.1.1.2.0'] = '1.3.6.1.4.1.999999.1.5';
        $fakeSnmp->scalars['1.3.6.1.2.1.1.1.0'] = 'DEMO-FAKE-OLT OS v1.2';
        $this->app->instance(SnmpClientInterface::class, $fakeSnmp);

        $oltAuto = new Olt([
            'kode_olt' => 'OLT-AUTO',
            'nama' => 'OLT Auto',
            'ip_address' => '10.20.30.3',
            'vendor' => null,
            'model' => null,
            'connection_type' => 'snmp',
        ]);
        $autoDriver = OltDriverFactory::create($oltAuto);
        $this->assertInstanceOf(ProfileDrivenSnmpDriver::class, $autoDriver);
        $this->assertSame('demo_fake', $autoDriver->getProfile()->id);
    }

    public function test_unmatched_vendor_uses_limited_generic_snmp_by_default_and_legacy_only_when_opted_in(): void
    {
        config([
            'olt.mock_mode' => false,
            'olt.legacy_drivers_enabled' => false,
            'olt.profiles_path' => sys_get_temp_dir() . '/empty_olt_profiles_' . uniqid(),
        ]);

        $zteOlt = new Olt([
            'kode_olt' => 'ZTE-UNVERIFIED',
            'nama' => 'ZTE Real Pending Profile',
            'ip_address' => '10.20.30.99',
            'vendor' => 'ZTE',
            'model' => 'C320',
            'connection_type' => 'snmp',
        ]);

        // No ZTE profile YAML exists -> falls back to GenericSnmpDriver (limited IF-MIB)
        $driver = OltDriverFactory::create($zteOlt);
        $this->assertInstanceOf(GenericSnmpDriver::class, $driver);
        $this->assertTrue($driver->getCapabilities()->limited);
        $this->assertFalse($driver->getCapabilities()->supports('onu_list'));

        // Legacy driver ONLY loaded when compatibility flag is true AND no profile exists
        config(['olt.legacy_drivers_enabled' => true]);
        $legacyWrapped = OltDriverFactory::create($zteOlt);
        $this->assertInstanceOf(LegacyOltDriverAdapter::class, $legacyWrapped);
    }

    public function test_profile_validator_rejects_oids_or_commands_without_source_and_validates_demo_fake(): void
    {
        $validator = new OltProfileValidator();

        $missingSource = [
            'id' => 'bad_vendor',
            'name' => 'Bad Vendor',
            'vendor' => 'BAD',
            'family' => 'X1',
            'models' => ['X1'],
            'verified' => false,
            'protocols' => ['onu_list' => 'snmp'],
            'snmp' => [
                'oids' => [
                    'onu_serial' => ['oid' => '1.3.6.1.4.1.999998.1', 'type' => 'table'],
                ],
            ],
            'status_map' => ['onu' => ['1' => 'bogus_status']],
        ];

        $errors = $validator->validate($missingSource);
        $this->assertNotEmpty($errors);
        $this->assertTrue(collect($errors)->contains(fn ($e) => str_contains($e, 'source')));
        $this->assertTrue(collect($errors)->contains(fn ($e) => str_contains($e, 'bogus_status')));

        // CLI validate command passes on demo_fake with --include-fake
        $this->artisan('olt:profile:validate', ['--include-fake' => true])
            ->assertExitCode(0);

        // Rejects temp file without source via CLI command
        $tmpFile = storage_path('framework/testing/invalid_olt_profile_' . uniqid() . '.yaml');
        @mkdir(dirname($tmpFile), 0777, true);
        file_put_contents($tmpFile, "id: test_no_src\nname: Test\nvendor: X\nfamily: Y\nmodels: [M1]\nverified: false\nprotocols:\n  alarms: cli\ncli:\n  commands:\n    show_alarms:\n      command: 'show alarms'\n");

        try {
            $this->artisan('olt:profile:validate', ['path' => $tmpFile])
                ->assertExitCode(1);
        } finally {
            @unlink($tmpFile);
        }
    }
}
