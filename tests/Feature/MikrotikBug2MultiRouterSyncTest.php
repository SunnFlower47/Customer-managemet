<?php

namespace Tests\Feature;

use App\Models\Mikrotik;
use App\Services\MikrotikService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\FakeRouterOsStream;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class MikrotikBug2MultiRouterSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        FakeRouterOsStream::register();
        FakeRouterOsStream::reset();
    }

    private function bindTestableMikrotikService(): void
    {
        $this->app->bind(MikrotikService::class, function () {
            return new class extends MikrotikService {
                public string $instanceId;

                public function __construct()
                {
                    $this->instanceId = uniqid('svc_', true);
                }

                protected function openSocket(Mikrotik $router, int $timeout = 5)
                {
                    return @fopen(FakeRouterOsStream::SCHEME . '://' . $router->ip_address, 'r+');
                }
            };
        });
    }

    public function test_sync_pppoe_returns_deleted_key_and_removes_stale_users_and_disconnects(): void
    {
        $this->bindTestableMikrotikService();

        $router = Mikrotik::create([
            'nama' => 'Router A',
            'ip_address' => '10.20.1.1',
            'port' => 8728,
            'username' => 'admin',
            'password' => TestCredentials::value('sync-a'),
        ]);

        // Seed stale user that was removed on MikroTik
        $router->pppoeUsers()->create([
            'username' => 'stale_user',
            'status' => 'enabled',
            'is_active' => false,
        ]);

        FakeRouterOsStream::configureRouter('10.20.1.1', [
            'secrets' => [
                ['.id' => '*1', 'name' => 'active_user', 'profile' => '10Mbps', 'disabled' => 'false'],
            ],
            'actives' => [],
            'profiles' => [['name' => '10Mbps', 'remote-address' => '10.0.0.10']],
        ]);

        $service = app(MikrotikService::class);
        $result = $service->syncPppoeUsers($router);

        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('deleted', $result);
        $this->assertSame(1, $result['deleted']);
        $this->assertDatabaseMissing('mikrotik_pppoe_users', [
            'mikrotik_id' => $router->id,
            'username' => 'stale_user',
        ]);
        $this->assertSame(1, FakeRouterOsStream::$routers['10.20.1.1']['closed_count'], 'Socket harus ditutup di finally via disconnect()');
        $this->assertNotEmpty(FakeRouterOsStream::$routers['10.20.1.1']['timeout_options'], 'stream_set_timeout() harus dipanggil saat koneksi');
    }

    public function test_multi_router_sync_command_isolates_routers_and_continues_when_one_fails(): void
    {
        $this->bindTestableMikrotikService();

        $router1 = Mikrotik::create([
            'nama' => 'Router Fail',
            'ip_address' => '10.20.2.1',
            'port' => 8728,
            'username' => 'admin',
            'password' => TestCredentials::value('sync-1'),
        ]);
        $router2 = Mikrotik::create([
            'nama' => 'Router Two',
            'ip_address' => '10.20.2.2',
            'port' => 8728,
            'username' => 'admin',
            'password' => TestCredentials::value('sync-2'),
        ]);
        $router3 = Mikrotik::create([
            'nama' => 'Router Three',
            'ip_address' => '10.20.2.3',
            'port' => 8728,
            'username' => 'admin',
            'password' => TestCredentials::value('sync-3'),
        ]);

        FakeRouterOsStream::configureRouter('10.20.2.1', ['fail_connect' => true]);
        FakeRouterOsStream::configureRouter('10.20.2.2', [
            'secrets' => [['.id' => '*1', 'name' => 'user_r2', 'profile' => '10Mbps', 'disabled' => 'false']],
            'actives' => [],
            'profiles' => [],
        ]);
        FakeRouterOsStream::configureRouter('10.20.2.3', [
            'secrets' => [['.id' => '*1', 'name' => 'user_r3', 'profile' => '20Mbps', 'disabled' => 'false']],
            'actives' => [],
            'profiles' => [],
        ]);

        Artisan::call('mikrotik:sync');

        $this->assertDatabaseHas('mikrotik_pppoe_users', [
            'mikrotik_id' => $router2->id,
            'username' => 'user_r2',
        ]);
        $this->assertDatabaseHas('mikrotik_pppoe_users', [
            'mikrotik_id' => $router3->id,
            'username' => 'user_r3',
        ]);
        $this->assertDatabaseMissing('mikrotik_pppoe_users', [
            'mikrotik_id' => $router3->id,
            'username' => 'user_r2',
        ]);
    }

    public function test_mikrotik_sync_schedule_uses_without_overlapping(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events())->filter(
            fn ($event) => str_contains((string) $event->command, 'mikrotik:sync')
        );

        $this->assertNotEmpty($events);
        $this->assertTrue($events->first()->withoutOverlapping, 'mikrotik:sync schedule harus menggunakan withoutOverlapping()');
    }
}
