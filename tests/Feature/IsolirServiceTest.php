<?php

namespace Tests\Feature;

use App\Events\IsolirFailed;
use App\Events\PelangganIsolated;
use App\Events\PelangganUnisolated;
use App\Models\IsolirLog;
use App\Models\Mikrotik;
use App\Models\Paket;
use App\Models\Pelanggan;
use App\Models\Penagih;
use App\Models\User;
use App\Services\IsolirService;
use App\Services\MikrotikService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\FakeRouterOsStream;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class IsolirServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        FakeRouterOsStream::register();
        FakeRouterOsStream::reset();
    }

    private function bindFakeMikrotikService(): void
    {
        $this->app->bind(MikrotikService::class, function () {
            return new class extends MikrotikService {
                protected function openSocket(Mikrotik $router, int $timeout = 5)
                {
                    return @fopen(FakeRouterOsStream::SCHEME . '://' . $router->ip_address, 'r+');
                }
            };
        });
    }

    private function createCustomerWithRouter(array $routerOverrides = [], array $pelangganOverrides = []): array
    {
        $paket = Paket::create(['nama_paket' => '20Mbps', 'harga' => 200000, 'aktif' => true]);
        $penagih = Penagih::create([
            'nama' => 'Kolektor',
            'email' => 'col_' . uniqid() . '@test.local',
            'no_hp' => '081234567890',
            'aktif' => true,
        ]);

        $router = Mikrotik::create(array_merge([
            'nama' => 'Router Isolir',
            'ip_address' => '10.60.0.1',
            'port' => 8728,
            'username' => 'admin',
            'password' => TestCredentials::value('isolir'),
            'isolir_profile' => 'ISOLIR_CUSTOM',
        ], $routerOverrides));

        $pelanggan = Pelanggan::create(array_merge([
            'nama' => 'Pelanggan Test',
            'pppoe' => 'client01@isp',
            'alamat' => 'Jl. Test',
            'no_hp' => '0811111111',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->subMonth(),
            'tanggal_pembayaran' => 5,
            'penagih_id' => $penagih->id,
            'status' => 'aktif',
            'mikrotik_id' => $router->id,
        ], $pelangganOverrides));

        return [$router, $pelanggan];
    }

    public function test_isolate_profile_mode_saves_original_state_kicks_session_and_unisolate_restores_original_profile(): void
    {
        Event::fake([PelangganIsolated::class, PelangganUnisolated::class, IsolirFailed::class]);
        config(['mikrotik.isolir.mode' => 'profile']);
        $this->bindFakeMikrotikService();

        [$router, $pelanggan] = $this->createCustomerWithRouter();
        $actor = User::factory()->create(['role' => 'admin']);

        FakeRouterOsStream::configureRouter('10.60.0.1', [
            'secrets' => [
                ['.id' => '*10', 'name' => 'client01@isp', 'profile' => 'PAKET_20M_ASLI', 'disabled' => 'false'],
            ],
            'actives' => [
                ['.id' => '*A10', 'name' => 'client01@isp', 'address' => '172.16.0.10'],
            ],
        ]);

        $service = app(IsolirService::class);
        $res = $service->isolate($pelanggan, 'Tunggakan', $actor);

        $this->assertTrue($res['success']);
        $this->assertSame('isolated', $res['status']);
        $this->assertSame('isolir', $pelanggan->fresh()->status);

        // Active session must have been kicked
        $this->assertCount(1, FakeRouterOsStream::$routers['10.60.0.1']['remove_calls']);
        $this->assertSame('*A10', FakeRouterOsStream::$routers['10.60.0.1']['remove_calls'][0]['.id']);

        // Router received per-router isolir_profile
        $this->assertSame('ISOLIR_CUSTOM', FakeRouterOsStream::$routers['10.60.0.1']['set_calls'][0]['profile']);

        // Original profile saved in isolir_logs
        $log = IsolirLog::where('pelanggan_id', $pelanggan->id)->where('action', 'isolate')->firstOrFail();
        $this->assertSame('PAKET_20M_ASLI', $log->previous_profile);
        $this->assertFalse($log->previous_disabled);
        $this->assertSame('ISOLIR_CUSTOM', $log->applied_profile);

        // Idempotent second call must NOT touch router or overwrite isolir_log
        $res2 = $service->isolate($pelanggan->fresh(), 'Tunggakan lagi', $actor);
        $this->assertSame('already_isolated', $res2['status']);
        $this->assertCount(1, FakeRouterOsStream::$routers['10.60.0.1']['set_calls']);

        Event::assertDispatched(PelangganIsolated::class, 1);

        // Unisolate must restore original profile 'PAKET_20M_ASLI', not hardcoded 'default'
        $unRes = $service->unisolate($pelanggan->fresh(), 'Sudah bayar', $actor);
        $this->assertTrue($unRes['success']);
        $this->assertSame('unisolated', $unRes['status']);
        $this->assertSame('aktif', $pelanggan->fresh()->status);
        $this->assertSame('PAKET_20M_ASLI', FakeRouterOsStream::$routers['10.60.0.1']['set_calls'][1]['profile']);
        $this->assertSame('no', FakeRouterOsStream::$routers['10.60.0.1']['set_calls'][1]['disabled']);
        $this->assertNotNull($log->fresh()->unisolated_at);

        Event::assertDispatched(PelangganUnisolated::class, 1);
        $this->assertDatabaseHas('audit_trails', ['event' => 'isolate', 'auditable_id' => $pelanggan->id]);
        $this->assertDatabaseHas('audit_trails', ['event' => 'unisolate', 'auditable_id' => $pelanggan->id]);

        // Idempotent unisolate on active customer
        $unRes2 = $service->unisolate($pelanggan->fresh(), 'Ulang', $actor);
        $this->assertSame('already_active', $unRes2['status']);
    }

    public function test_isolate_disable_mode_disables_secret_and_restores_on_unisolate(): void
    {
        config(['mikrotik.isolir.mode' => 'disable']);
        $this->bindFakeMikrotikService();

        [$router, $pelanggan] = $this->createCustomerWithRouter(['ip_address' => '10.60.0.2']);

        FakeRouterOsStream::configureRouter('10.60.0.2', [
            'secrets' => [
                ['.id' => '*11', 'name' => 'client01@isp', 'profile' => 'PAKET_10M', 'disabled' => 'false'],
            ],
            'actives' => [],
        ]);

        $service = app(IsolirService::class);
        $res = $service->isolate($pelanggan, 'Mode disable');

        $this->assertSame('isolated', $res['status']);
        $this->assertSame('yes', FakeRouterOsStream::$routers['10.60.0.2']['set_calls'][0]['disabled']);
        $this->assertArrayNotHasKey('profile', FakeRouterOsStream::$routers['10.60.0.2']['set_calls'][0]);

        $unRes = $service->unisolate($pelanggan->fresh(), 'Lunas');
        $this->assertSame('unisolated', $unRes['status']);
        $this->assertSame('no', FakeRouterOsStream::$routers['10.60.0.2']['set_calls'][1]['disabled']);
        $this->assertSame('PAKET_10M', FakeRouterOsStream::$routers['10.60.0.2']['set_calls'][1]['profile']);
    }

    public function test_pelanggan_without_mikrotik_id_or_missing_on_router_returns_skipped_and_keeps_status(): void
    {
        $this->bindFakeMikrotikService();
        $service = app(IsolirService::class);

        // Case 1: No mikrotik_id
        [$router, $noRouterPelanggan] = $this->createCustomerWithRouter(
            ['ip_address' => '10.60.0.3'],
            ['pppoe' => 'norouter@isp', 'mikrotik_id' => null]
        );
        $res1 = $service->isolate($noRouterPelanggan, 'Tagihan telat');
        $this->assertFalse($res1['success']);
        $this->assertSame('skipped', $res1['status']);
        $this->assertSame('aktif', $noRouterPelanggan->fresh()->status);

        // Case 2: Has mikrotik_id, but secret not present on router
        [$router2, $missingSecretPelanggan] = $this->createCustomerWithRouter(
            ['ip_address' => '10.60.0.4'],
            ['pppoe' => 'ghost@isp']
        );
        FakeRouterOsStream::configureRouter('10.60.0.4', ['secrets' => []]);

        $res2 = $service->isolate($missingSecretPelanggan, 'Tagihan telat');
        $this->assertFalse($res2['success']);
        $this->assertSame('skipped', $res2['status']);
        $this->assertSame('aktif', $missingSecretPelanggan->fresh()->status);
        $this->assertDatabaseHas('audit_trails', ['event' => 'isolate_skipped', 'auditable_id' => $missingSecretPelanggan->id]);
    }

    public function test_router_failure_keeps_pelanggan_status_aktif_and_dispatches_isolir_failed(): void
    {
        Event::fake([IsolirFailed::class, PelangganIsolated::class]);
        $this->bindFakeMikrotikService();

        [$router, $pelanggan] = $this->createCustomerWithRouter(['ip_address' => '10.60.0.5']);
        FakeRouterOsStream::configureRouter('10.60.0.5', ['fail_connect' => true]);

        $res = app(IsolirService::class)->isolate($pelanggan, 'Tagihan telat');

        $this->assertFalse($res['success']);
        $this->assertSame('failed', $res['status']);
        $this->assertSame('aktif', $pelanggan->fresh()->status, 'Status pelanggan TIDAK boleh berubah ke isolir jika router gagal');

        Event::assertDispatched(IsolirFailed::class, 1);
        Event::assertNotDispatched(PelangganIsolated::class);
        $this->assertDatabaseHas('audit_trails', ['event' => 'isolate_failed', 'auditable_id' => $pelanggan->id]);
    }
}
