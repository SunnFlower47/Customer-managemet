<?php

namespace Tests\Feature;

use App\Contracts\Olt\SnmpClientInterface;
use App\DataTransferObjects\Olt\OnuData;
use App\Drivers\ProfileDrivenSnmpDriver;
use App\Models\Olt;
use App\Models\Onu;
use App\Services\Olt\Profiles\OltProfileRegistry;
use App\Services\Olt\Profiles\OltProfileValidator;
use App\Services\Olt\Profiles\ProfileDataMapper;
use App\Services\Olt\Transports\SnmpClient;
use App\Services\OltDriverFactory;
use App\Services\OltRealtimeMonitoringService;
use App\ValueObjects\Olt\PonLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Support\FakeSnmpClient;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class OltZteProfilesAndEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function makeOlt(array $overrides = []): Olt
    {
        return Olt::create(array_merge([
            'kode_olt' => 'OLT-ZTE-' . uniqid(),
            'nama' => 'ZTE Test OLT',
            'ip_address' => '10.99.0.10',
            'port' => 161,
            'snmp_community' => TestCredentials::value('zte-ro'),
            'snmp_version' => '2c',
            'vendor' => 'ZTE',
            'model' => 'C320',
            'connection_type' => 'snmp',
            'status' => 'online',
        ], $overrides));
    }

    public function test_all_three_zte_profiles_are_valid_unverified_and_read_only(): void
    {
        $registry = new OltProfileRegistry();
        $profiles = $registry->all();

        foreach (['zte_c3xx_mib1012', 'zte_c3xx_v21_mib1082', 'zte_c600_titan'] as $id) {
            $this->assertArrayHasKey($id, $profiles, "Profil {$id} harus dimuat di registry.");
            $p = $profiles[$id];
            $this->assertFalse($p->verified, "Profil {$id} wajib verified=false.");
            $this->assertFalse($p->isFake, "Profil {$id} bukan profil fake.");
            $this->assertNull($p->protocolFor('provision_onu'));
            $this->assertNull($p->protocolFor('reboot_onu'));
            $this->assertNull($p->protocolFor('unregister_onu'));
            $this->assertNull($p->protocolFor('apply_service_config'));

            $summary = $p->confidenceSummary();
            $this->assertGreaterThan(0, $summary['total']);
        }

        $this->artisan('olt:profile:validate')->assertExitCode(0);
    }

    public function test_validator_rejects_non_fake_oid_or_cli_command_without_source(): void
    {
        $validator = new OltProfileValidator();
        $errors = $validator->validate([
            'id' => 'zte_no_source_entry',
            'name' => 'ZTE Missing Entry Source',
            'vendor' => 'ZTE',
            'family' => 'zte-test',
            'models' => ['C320'],
            'source' => 'docs/olt/zte-research.md',
            'verified' => false,
            'is_fake' => false,
            'protocols' => ['onu_list' => 'snmp'],
            'snmp' => [
                'oids' => [
                    'onu_serial' => [
                        'oid' => '1.3.6.1.4.1.3902.1012.3.28.1.1.5',
                        'type' => 'octet_hex',
                    ],
                ],
            ],
            'cli' => [
                'commands' => [
                    'show_card' => [
                        'command' => 'show card',
                    ],
                ],
            ],
        ]);

        $joined = implode(' ', $errors);
        $this->assertStringContainsString("Definisi OID 'onu_serial' wajib memiliki field 'source'", $joined);
        $this->assertStringContainsString("Command CLI 'show_card' wajib memiliki field 'source'", $joined);
    }

    public function test_conflict_1_dual_subtree_c3xx_v21_ambiguity_and_manual_override_priority(): void
    {
        $olt = $this->makeOlt(['model' => 'C320', 'profile_id' => null]);

        // Both .1012 (0-based 3=online) and .1082 (1-based 4=online) respond (C300/C320 V2.1.0 case)
        $fakeSnmp = new FakeSnmpClient([
            '1.3.6.1.2.1.1.1.0' => 'ZXA10 C320 V2.1.0',
            '1.3.6.1.2.1.1.2.0' => '1.3.6.1.4.1.3902.1015.1000',
            '1.3.6.1.4.1.3902.1012.3.28.2.1.4.268501248.1' => '3',
            '1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4.285278465.1' => '4',
        ]);

        $registry = new OltProfileRegistry();
        $resolved = $registry->resolveWithMeta($olt, [
            'sysDescr' => 'ZXA10 C320 V2.1.0',
            'sysObjectID' => '1.3.6.1.4.1.3902.1015.1000',
        ], $fakeSnmp);

        $this->assertSame('zte_c3xx_v21_mib1082', $resolved['profile']?->id);
        $this->assertSame('auto', $resolved['selection_mode']);
        $this->assertNotNull($resolved['warning']);
        $this->assertStringContainsString('ambigu', strtolower($resolved['warning']));
        $this->assertContains('zte_c3xx_mib1012', $resolved['matched_profiles']);
        $this->assertContains('zte_c3xx_v21_mib1082', $resolved['matched_profiles']);

        // Manual override ALWAYS wins over auto-detect even when sysObjectID points to C600
        $olt->update(['profile_id' => 'zte_c3xx_mib1012']);
        $manual = $registry->resolveWithMeta($olt, [
            'sysObjectID' => '1.3.6.1.4.1.3902.1082.1001.600.1',
            'sysDescr' => 'ZXA10 C600 Titan',
        ], $fakeSnmp);

        $this->assertSame('zte_c3xx_mib1012', $manual['profile']?->id);
        $this->assertSame('manual', $manual['selection_mode']);
        $this->assertNull($manual['warning']);
    }

    public function test_auto_detect_c600_via_sys_object_id_prefix(): void
    {
        $olt = $this->makeOlt(['model' => 'C600', 'profile_id' => null]);
        $registry = new OltProfileRegistry();

        $resolved = $registry->resolveWithMeta($olt, [
            'sysObjectID' => '1.3.6.1.4.1.3902.1082.1001.600.1.2',
            'sysDescr' => 'ZTE Titan C600 V1.2.2',
        ]);

        $this->assertSame('zte_c600_titan', $resolved['profile']?->id);
        $this->assertSame('auto', $resolved['selection_mode']);
        $this->assertNull($resolved['warning']);
    }

    public function test_conflict_2_enum_0_based_1012_vs_1_based_1082_and_new_db_statuses(): void
    {
        $registry = new OltProfileRegistry();
        $p1012 = $registry->get('zte_c3xx_mib1012');
        $p1082 = $registry->get('zte_c3xx_v21_mib1082');

        // .1012 (0-based)
        $this->assertSame('syncing', $p1012->mapOnuStatus('0'));
        $this->assertSame('los', $p1012->mapOnuStatus('1'));
        $this->assertSame('online', $p1012->mapOnuStatus('3'));
        $this->assertSame('dying_gasp', $p1012->mapOnuStatus('4'));
        $this->assertSame('auth_failed', $p1012->mapOnuStatus('5'));
        $this->assertSame('offline', $p1012->mapOnuStatus('6'));

        // .1082 (1-based)
        $this->assertSame('syncing', $p1082->mapOnuStatus('1'));
        $this->assertSame('los', $p1082->mapOnuStatus('2'));
        $this->assertSame('online', $p1082->mapOnuStatus('4'));
        $this->assertSame('dying_gasp', $p1082->mapOnuStatus('5'));
        $this->assertSame('auth_failed', $p1082->mapOnuStatus('6'));
        $this->assertSame('offline', $p1082->mapOnuStatus('7'));

        // Ensure DB accepts new statuses auth_failed and syncing
        $olt = $this->makeOlt();
        $onuAuth = Onu::create([
            'olt_id' => $olt->id,
            'serial_number' => 'ZTEG11112222',
            'status' => 'auth_failed',
        ]);
        $onuSync = Onu::create([
            'olt_id' => $olt->id,
            'serial_number' => 'ZTEG33334444',
            'status' => 'syncing',
        ]);

        $this->assertSame('auth_failed', $onuAuth->fresh()->status);
        $this->assertSame('syncing', $onuSync->fresh()->status);
    }

    public function test_conflict_3_serial_octet_hex_printable_ascii_tail_and_prefix_stripping(): void
    {
        // Edge case: last 4 bytes are 0x41 0x42 0x43 0x44 ('ABCD' printable ASCII)
        // Must decode to ZTEG41424344, NOT ZTEGABCD!
        $rawBinary = "ZTEGABCD";
        $this->assertSame('ZTEG41424344', ProfileDataMapper::decodeOctetHexSerial($rawBinary));

        // SNMP Hex-STRING representation
        $hexString = 'Hex-STRING: 5A 54 45 47 41 42 43 44';
        $this->assertSame('ZTEG41424344', ProfileDataMapper::decodeOctetHexSerial($hexString));

        // C320 V2.1.0 string SN with "1," prefix
        $this->assertSame('ZTEGC1234567', ProfileDataMapper::decodeOctetHexSerial('1,ZTEGC1234567', '1,'));
    }

    public function test_index_decoder_and_1012_collision_avoidance_via_ifname(): void
    {
        // Verify research examples for .1012
        $idx1012 = ProfileDataMapper::encodeIndex(2, 1, 'zte_1012');
        $this->assertSame(268566784, $idx1012);
        $dec1012 = ProfileDataMapper::decodeIndex($idx1012, ['scheme' => 'zte_1012']);
        $this->assertSame(['frame' => 1, 'slot' => 2, 'port' => 1], $dec1012);

        // Verify research examples for .1082
        $idx1082 = ProfileDataMapper::encodeIndex(5, 16, 'zte_1082');
        $this->assertSame(285279504, $idx1082);
        $dec1082 = ProfileDataMapper::decodeIndex($idx1082, ['scheme' => 'zte_1082']);
        $this->assertSame(['frame' => 1, 'slot' => 5, 'port' => 16], $dec1082);

        // Collision scenario on .1012:
        // IF-MIB assigns ifIndex=268501248 to gpon-olt_1/2/1 (slot 2!), while .1012 ONU prefix 268501248 is slot 1, port 1.
        // map_via_ifname must map by decoded (slot, port), NOT equate raw ifIndex!
        $olt = $this->makeOlt(['profile_id' => 'zte_c3xx_mib1012']);
        $slot1Port1Prefix = ProfileDataMapper::encodeIndex(1, 1, 'zte_1012'); // 268501248
        $fakeSnmp = new FakeSnmpClient(
            oids: [
                '1.3.6.1.2.1.31.1.1.1.1.' . $slot1Port1Prefix => 'gpon-olt_1/2/1', // colliding ifIndex
                '1.3.6.1.2.1.31.1.1.1.1.999001' => 'gpon-olt_1/1/1',              // actual slot 1 port 1
                "1.3.6.1.4.1.3902.1012.3.28.1.1.5.{$slot1Port1Prefix}.7" => 'ZTEGABCD',
                "1.3.6.1.4.1.3902.1012.3.28.2.1.4.{$slot1Port1Prefix}.7" => '3',
            ],
            rawOids: [
                "1.3.6.1.4.1.3902.1012.3.28.1.1.5.{$slot1Port1Prefix}.7" => 'Hex-STRING: 5A 54 45 47 41 42 43 44',
            ]
        );

        $profile = (new OltProfileRegistry())->get('zte_c3xx_mib1012');
        $driver = new ProfileDrivenSnmpDriver($olt, $profile, $fakeSnmp, 'manual');
        $res = $driver->pollAllOnus();

        $this->assertTrue($res->success);
        $this->assertCount(1, $res->data);
        /** @var OnuData $onu */
        $onu = $res->data[0];
        $this->assertSame('ZTEG41424344', $onu->serialNumber);
        $this->assertSame(1, $onu->location->slot);
        $this->assertSame(1, $onu->location->port);
        $this->assertSame(7, $onu->location->onuId);
        $this->assertSame('gpon-olt_1/1/1', $onu->extra['mapped_via_ifname']);
    }

    public function test_conflict_4_and_5_onu_type_and_last_down_cause_across_three_families(): void
    {
        $registry = new OltProfileRegistry();

        // Family 1: .1012
        $idx1012 = ProfileDataMapper::encodeIndex(1, 2, 'zte_1012');
        $snmp1012 = new FakeSnmpClient([
            "1.3.6.1.4.1.3902.1012.3.28.1.1.5.{$idx1012}.1" => 'Hex-STRING: 5A 54 45 47 00 00 00 01',
            "1.3.6.1.4.1.3902.1012.3.28.1.1.1.{$idx1012}.1" => 'F609',
            "1.3.6.1.4.1.3902.1012.3.28.2.1.4.{$idx1012}.1" => '4', // dying_gasp (0-based)
            "1.3.6.1.4.1.3902.1012.3.28.2.1.7.{$idx1012}.1" => '9', // DyingGasp
        ]);
        $d1012 = new ProfileDrivenSnmpDriver($this->makeOlt(), $registry->get('zte_c3xx_mib1012'), $snmp1012);
        $onu1012 = $d1012->pollAllOnus()->data[0];
        $this->assertSame('F609', $onu1012->model);
        $this->assertSame('dying_gasp', $onu1012->status);
        $this->assertSame('DyingGasp', $onu1012->lastDownCause);

        // Family 2: C3xx V2.1.0 .1082 (onu_type comes from .1012.3.50.11.2.1.17 with zte_1012 index override)
        $idx1082 = ProfileDataMapper::encodeIndex(1, 2, 'zte_1082');
        $snmpV21 = new FakeSnmpClient([
            "1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.18.{$idx1082}.1" => '1,ZTEG00000002',
            "1.3.6.1.4.1.3902.1012.3.50.11.2.1.17.{$idx1012}.1" => 'F670L',
            "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4.{$idx1082}.1" => '4', // online (1-based)
            "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.7.{$idx1082}.1" => '9', // PowerOff
        ]);
        $dV21 = new ProfileDrivenSnmpDriver($this->makeOlt(), $registry->get('zte_c3xx_v21_mib1082'), $snmpV21);
        $onuV21 = $dV21->pollAllOnus()->data[0];
        $this->assertSame('ZTEG00000002', $onuV21->serialNumber);
        $this->assertSame('F670L', $onuV21->model);
        $this->assertSame('online', $onuV21->status);
        $this->assertSame('PowerOff', $onuV21->lastDownCause);

        // Family 3: C600 Titan (.1082.500.20.2.1.2.1.{3,8}, no last_down_cause table)
        $snmpC600 = new FakeSnmpClient([
            "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3.{$idx1082}.1" => 'Hex-STRING: 48 57 54 43 19 0A 7E B8',
            "1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.8.{$idx1082}.1" => 'EG8021V5',
            "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4.{$idx1082}.1" => '5', // dying_gasp
        ]);
        $dC600 = new ProfileDrivenSnmpDriver($this->makeOlt(['model' => 'C600']), $registry->get('zte_c600_titan'), $snmpC600);
        $onuC600 = $dC600->pollAllOnus()->data[0];
        $this->assertSame('HWTC190A7EB8', $onuC600->serialNumber);
        $this->assertSame('EG8021V5', $onuC600->model);
        $this->assertSame('dying_gasp', $onuC600->status);
        $this->assertNull($onuC600->lastDownCause);
    }

    public function test_conflict_6_rx_scale_strategies_sentinels_and_out_of_range(): void
    {
        $linear = ['strategy' => 'linear_0_002_minus_30', 'sentinels' => [65535, -32768], 'min_sentinel' => -80000, 'max_sentinel' => 2147480000];
        $multi = ['strategy' => 'multi_range', 'sentinels' => [65535, -32768], 'min_sentinel' => -80000, 'max_sentinel' => 2147480000];

        // Research examples
        $this->assertSame(['value' => -19.4, 'out_of_range' => false, 'sentinel' => false], ProfileDataMapper::scaleRxPower(5300, $linear));
        $this->assertSame(['value' => -19.4, 'out_of_range' => false, 'sentinel' => false], ProfileDataMapper::scaleRxPower(5300, $multi));
        $this->assertSame(['value' => -33.008, 'out_of_range' => false, 'sentinel' => false], ProfileDataMapper::scaleRxPower(64032, $multi));
        $this->assertSame(['value' => -19.4, 'out_of_range' => false, 'sentinel' => false], ProfileDataMapper::scaleRxPower(-19400, $multi));
        $this->assertSame(['value' => -19.4, 'out_of_range' => false, 'sentinel' => false], ProfileDataMapper::scaleRxPower(-194, $multi));

        // Sentinels -> null without out_of_range flag
        foreach ([65535, -32768, -80000, 2147483647] as $sentinel) {
            $res = ProfileDataMapper::scaleRxPower($sentinel, $multi);
            $this->assertNull($res['value']);
            $this->assertFalse($res['out_of_range']);
            $this->assertTrue($res['sentinel']);
        }

        // Out of range (-40..+10 dBm) -> null + rx_out_of_range=true
        $tooHigh = ProfileDataMapper::scaleRxPower(25000, $linear); // 25000*0.002 - 30 = +20 dBm
        $this->assertNull($tooHigh['value']);
        $this->assertTrue($tooHigh['out_of_range']);

        $tooLow = ProfileDataMapper::scaleRxPower(-45000, $multi); // -45 dBm
        $this->assertNull($tooLow['value']);
        $this->assertTrue($tooLow['out_of_range']);
    }

    public function test_conflict_7_port_format_and_cli_parsers_with_third_party_sample_fixtures(): void
    {
        $registry = new OltProfileRegistry();
        $pC3xx = $registry->get('zte_c3xx_mib1012');
        $pC600 = $registry->get('zte_c600_titan');

        $pon = new PonLocation(1, 3, 1);
        $onu = new PonLocation(1, 3, 1, 5);
        $this->assertSame('gpon-olt_1/3/1', $pon->formatPort($pC3xx->ponPortTemplate()));
        $this->assertSame('gpon-onu_1/3/1:5', $onu->formatOnu($pC3xx->onuPortTemplate()));
        $this->assertSame('gpon_olt-1/3/1', $pon->formatPort($pC600->ponPortTemplate()));
        $this->assertSame('gpon_onu-1/3/1:5', $onu->formatOnu($pC600->onuPortTemplate()));

        // C320 uncfg fixture + unparsed header line detection
        $uncfgRaw = file_get_contents(base_path('tests/Fixtures/Olt/Zte/c320_uncfg.txt'));
        $uncfgParsed = ProfileDataMapper::parseCliWithUnparsed($uncfgRaw, $pC3xx->cli['commands']['show_unconfigured']['parser']);
        $this->assertCount(1, $uncfgParsed['rows']);
        $this->assertSame('ZTEGCD7D2FD6', $uncfgParsed['rows'][0]['serial_number']);
        $this->assertNotEmpty($uncfgParsed['unparsed_lines']); // "OnuIndex Sn State" header

        // C300 & C600 show pon power onu-rx
        $c300Rx = ProfileDataMapper::parseCliWithUnparsed(
            file_get_contents(base_path('tests/Fixtures/Olt/Zte/c300_onu_rx.txt')),
            $pC3xx->cli['commands']['show_pon_power_onu_rx']['parser']
        );
        $this->assertSame('-20.53', $c300Rx['rows'][0]['rx_power']);

        $c600Rx = ProfileDataMapper::parseCliWithUnparsed(
            file_get_contents(base_path('tests/Fixtures/Olt/Zte/c600_onu_rx.txt')),
            $pC600->cli['commands']['show_pon_power_onu_rx']['parser']
        );
        $this->assertSame('-21.55', $c600Rx['rows'][0]['rx_power']);

        // Attenuation
        $att = ProfileDataMapper::parseCliWithUnparsed(
            file_get_contents(base_path('tests/Fixtures/Olt/Zte/c300_attenuation.txt')),
            $pC3xx->cli['commands']['show_pon_power_attenuation']['parser']
        );
        $this->assertCount(2, $att['rows']);
        $this->assertSame('-20.850', $att['rows'][0]['olt_rx']);
        $this->assertSame('-18.210', $att['rows'][1]['onu_rx']);

        // C600 detail-info, show fan, show processor
        $detail = ProfileDataMapper::parseCliWithUnparsed(
            file_get_contents(base_path('tests/Fixtures/Olt/Zte/c600_detail_info.txt')),
            $pC600->cli['commands']['show_onu_detail_info']['parser']
        );
        $this->assertGreaterThanOrEqual(6, count($detail['rows']));

        $fan = ProfileDataMapper::parseCliWithUnparsed(
            file_get_contents(base_path('tests/Fixtures/Olt/Zte/c600_show_fan.txt')),
            $pC600->cli['commands']['show_fan']['parser']
        );
        $this->assertSame('44', $fan['rows'][0]['speed_pct']);

        $proc = ProfileDataMapper::parseCliWithUnparsed(
            file_get_contents(base_path('tests/Fixtures/Olt/Zte/c600_show_processor.txt')),
            $pC600->cli['commands']['show_processor']['parser']
        );
        $this->assertSame('PFU-1/3/0', $proc['rows'][0]['board']);
        $this->assertSame('37', $proc['rows'][0]['cpu_5s']);

        // Confirm show_version and show_gpon_onu_state parsers do NOT exist (unverified in research)
        $this->assertArrayNotHasKey('show_version', $pC3xx->cli['commands']);
        $this->assertArrayNotHasKey('show_gpon_onu_state', $pC3xx->cli['commands']);
        $this->assertArrayNotHasKey('show_version', $pC600->cli['commands']);
    }

    public function test_snmp_walk_rejects_max_repetitions_zero(): void
    {
        $olt = $this->makeOlt();
        $realClient = new SnmpClient();

        $this->expectException(InvalidArgumentException::class);
        $realClient->resolveMaxRepetitions(0);
    }

    public function test_fake_snmp_walk_also_rejects_max_repetitions_zero(): void
    {
        $olt = $this->makeOlt();
        $fake = new FakeSnmpClient();

        $this->expectException(InvalidArgumentException::class);
        $fake->walk($olt, '1.3.6.1.2.1.1', 10, 0, false, 0);
    }

    public function test_optional_rx_column_failure_does_not_abort_poll_and_preserves_old_rx_power(): void
    {
        $olt = $this->makeOlt(['profile_id' => 'zte_c3xx_v21_mib1082']);
        $onu = Onu::create([
            'olt_id' => $olt->id,
            'serial_number' => 'ZTEG99887766',
            'status' => 'offline',
            'rx_power' => -18.75,
        ]);

        $idx = ProfileDataMapper::encodeIndex(1, 1, 'zte_1082');
        $fakeSnmp = new FakeSnmpClient([
            '1.3.6.1.2.1.1.1.0' => 'ZXA10 C320 V2.1.0',
            '1.3.6.1.2.1.1.2.0' => '1.3.6.1.4.1.3902.1082.1001.3',
            '1.3.6.1.2.1.1.3.0' => '12345',
            '1.3.6.1.2.1.1.5.0' => 'OLT-LAB',
            "1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.18.{$idx}.1" => '1,ZTEG99887766',
            "1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.4.{$idx}.1" => '4', // online
        ]);
        // Force RX power column walk to timeout
        $fakeSnmp->timeoutPrefixes = ['1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10'];

        $this->app->instance(SnmpClientInterface::class, $fakeSnmp);
        config(['olt.monitoring.rx_polling_interval' => 0]);

        $driver = OltDriverFactory::create($olt, [], false);
        $batch = $driver->pollAllOnus();

        $this->assertTrue($batch->success);
        $this->assertTrue($batch->meta['rx_poll_failed']);
        $this->assertCount(1, $batch->data);
        $this->assertSame('online', $batch->data[0]->status);

        // Run OltRealtimeMonitoringService and confirm old rx_power (-18.75) is preserved (not overwritten with null)
        $monitor = app(OltRealtimeMonitoringService::class);
        $monitor->monitorOlt($olt);

        $freshOnu = $onu->fresh();
        $this->assertSame('online', $freshOnu->status);
        $this->assertEquals(-18.75, (float) $freshOnu->rx_power);
    }

    public function test_c600_snmp_uncfg_discovery_and_c3xx_1015_hardware_health(): void
    {
        $registry = new OltProfileRegistry();

        // C600 SNMP uncfg discovery
        $idx = ProfileDataMapper::encodeIndex(2, 4, 'zte_1082');
        $snmpC600 = new FakeSnmpClient([
            "1.3.6.1.4.1.3902.1082.500.2.2.11.2.1.2.{$idx}.1" => 'Hex-STRING: 5A 54 45 47 AB CD EF 01',
            "1.3.6.1.4.1.3902.1082.500.2.2.11.2.1.8.{$idx}.1" => 'F660',
            "1.3.6.1.4.1.3902.1082.500.2.2.11.2.1.10.{$idx}.1" => 'V8.0.10P1T2',
        ]);
        $dC600 = new ProfileDrivenSnmpDriver($this->makeOlt(['model' => 'C600']), $registry->get('zte_c600_titan'), $snmpC600);
        $uncfg = $dC600->discoverUnconfiguredOnus();
        $this->assertTrue($uncfg->success);
        $this->assertCount(1, $uncfg->data);
        $this->assertSame('ZTEGABCDEF01', $uncfg->data[0]['serial_number']);
        $this->assertSame('F660', $uncfg->data[0]['model']);

        // C3xx .1015 hardware health
        $snmp1015 = new FakeSnmpClient([
            '1.3.6.1.4.1.3902.1015.2.1.3.2.0' => '42',
            '1.3.6.1.4.1.3902.1015.2.1.3.10.10.10.1.7.1' => '3400',
            '1.3.6.1.4.1.3902.1015.2.1.1.3.1.9.1.1.3' => '28',
            '1.3.6.1.4.1.3902.1015.2.1.1.3.1.11.1.1.3' => '51',
        ]);
        $dC3xx = new ProfileDrivenSnmpDriver($this->makeOlt(), $registry->get('zte_c3xx_mib1012'), $snmp1015);
        $hw = $dC3xx->getHardwareHealth();
        $this->assertTrue($hw->success);
        $this->assertSame(42.0, $hw->data['temperature']);
        $this->assertSame(3400, $hw->data['fans'][0]['rpm']);
        $this->assertSame(28, $hw->data['cards']['1.1.3']['cpu_pct']);
        $this->assertSame(51, $hw->data['cards']['1.1.3']['mem_pct']);
    }
}
