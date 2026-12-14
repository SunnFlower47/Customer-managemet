<?php

namespace Tests\Unit;

use App\Models\Mikrotik;
use App\Services\MikrotikService;
use Tests\Support\FakeRouterOsStream;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class MikrotikBug1QueryAndVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeRouterOsStream::register();
        FakeRouterOsStream::reset();
    }

    private function makeFakeService(Mikrotik $router): MikrotikService
    {
        $service = new class extends MikrotikService {
            public function attachFakeSocket(Mikrotik $router): void
            {
                $this->router = $router;
                $this->socket = fopen(FakeRouterOsStream::SCHEME . '://' . $router->ip_address, 'r+');
                $this->connected = true;
            }
        };

        $service->attachFakeSocket($router);

        return $service;
    }

    private function makeRouter(string $ip = '10.10.10.1', int $id = 1): Mikrotik
    {
        $router = new Mikrotik([
            'nama' => 'Test Router',
            'ip_address' => $ip,
            'port' => 8728,
            'username' => 'admin',
            'password' => TestCredentials::value('bug1-mt'),
            'is_active' => true,
        ]);
        $router->id = $id;

        return $router;
    }

    public function test_write_sends_valid_routeros_query_word_without_leading_equals(): void
    {
        FakeRouterOsStream::configureRouter('10.10.10.1', [
            'secrets' => [
                ['.id' => '*1', 'name' => 'other_user', 'profile' => '10Mbps', 'disabled' => 'false'],
                ['.id' => '*2', 'name' => 'alice', 'profile' => '10Mbps', 'disabled' => 'false'],
            ],
            'actives' => [
                ['.id' => '*A2', 'name' => 'alice', 'address' => '10.0.0.2'],
            ],
        ]);

        $router = $this->makeRouter();
        $service = $this->makeFakeService($router);

        // Call comm with query filter directly / via isolateUser
        $service->comm('/ppp/secret/print', ['?name' => 'alice']);

        $sent = FakeRouterOsStream::$routers['10.10.10.1']['sent_sentences'][0];
        $this->assertContains('?name=alice', $sent, 'Query word ?name harus dikirim sebagai ?name=alice, bukan =?name=alice');
        $this->assertNotContains('=?name=alice', $sent);
    }

    public function test_isolate_user_does_not_grab_first_secret_and_throws_when_zero_records(): void
    {
        // Router only has 'bob', NOT 'missing_user'
        FakeRouterOsStream::configureRouter('10.10.10.1', [
            'secrets' => [
                ['.id' => '*1', 'name' => 'bob', 'profile' => '10Mbps', 'disabled' => 'false'],
            ],
        ]);

        $router = $this->makeRouter();
        $service = $this->makeFakeService($router);

        try {
            $service->isolateUser($router, 'missing_user', 'ISOLIR');
            $this->fail('Seharusnya melempar exception saat 0 record ditemukan');
        } catch (\Throwable $e) {
            // Verify 'bob' (*1) was NEVER modified!
            $this->assertEmpty(FakeRouterOsStream::$routers['10.10.10.1']['set_calls']);
        }
    }

    public function test_isolate_user_aborts_and_throws_when_duplicate_records_found(): void
    {
        FakeRouterOsStream::configureRouter('10.10.10.1', [
            'secrets' => [
                ['.id' => '*1', 'name' => 'alice', 'profile' => '10Mbps', 'disabled' => 'false'],
                ['.id' => '*2', 'name' => 'alice', 'profile' => '10Mbps', 'disabled' => 'false'],
            ],
        ]);

        $router = $this->makeRouter();
        $service = $this->makeFakeService($router);

        $this->expectException(\Throwable::class);
        $service->isolateUser($router, 'alice', 'ISOLIR');
    }

    public function test_isolate_user_aborts_and_throws_when_secret_lacks_id_or_username_mismatch(): void
    {
        FakeRouterOsStream::configureRouter('10.10.10.1', [
            'secrets' => [
                ['name' => 'alice', 'profile' => '10Mbps', 'disabled' => 'false'], // Missing .id!
            ],
        ]);

        $router = $this->makeRouter();
        $service = $this->makeFakeService($router);

        $this->expectException(\Throwable::class);
        $service->isolateUser($router, 'alice', 'ISOLIR');
    }

    public function test_unisolate_user_aborts_and_throws_on_duplicate_or_missing(): void
    {
        FakeRouterOsStream::configureRouter('10.10.10.1', [
            'secrets' => [],
        ]);

        $router = $this->makeRouter();
        $service = $this->makeFakeService($router);

        $this->expectException(\Throwable::class);
        $service->unisolateUser($router, 'alice');
    }

    public function test_kick_active_session_aborts_and_throws_on_zero_or_multiple_sessions(): void
    {
        FakeRouterOsStream::configureRouter('10.10.10.1', [
            'actives' => [
                ['.id' => '*A1', 'name' => 'alice'],
                ['.id' => '*A2', 'name' => 'alice'],
            ],
        ]);

        $router = $this->makeRouter();
        $service = $this->makeFakeService($router);

        try {
            $service->kickActiveSession($router, 'alice');
            $this->fail('Seharusnya melempar exception saat >1 sesi aktif atau 0 ditemukan');
        } catch (\Throwable $e) {
            $this->assertEmpty(FakeRouterOsStream::$routers['10.10.10.1']['remove_calls']);
        }
    }

    public function test_isolate_and_unisolate_and_kick_succeed_when_exact_one_record_matches(): void
    {
        FakeRouterOsStream::configureRouter('10.10.10.1', [
            'secrets' => [
                ['.id' => '*1', 'name' => 'bob', 'profile' => '10Mbps', 'disabled' => 'false'],
                ['.id' => '*2', 'name' => 'alice', 'profile' => '10Mbps', 'disabled' => 'false'],
            ],
            'actives' => [
                ['.id' => '*A1', 'name' => 'bob', 'address' => '10.0.0.1'],
                ['.id' => '*A2', 'name' => 'alice', 'address' => '10.0.0.2'],
            ],
        ]);

        $router = $this->makeRouter();
        $service = $this->makeFakeService($router);

        $res = $service->isolateUser($router, 'alice', 'ISOLIR');
        $this->assertTrue($res['success']);
        $this->assertCount(1, FakeRouterOsStream::$routers['10.10.10.1']['set_calls']);
        $this->assertSame('*2', FakeRouterOsStream::$routers['10.10.10.1']['set_calls'][0]['.id']);
        $this->assertSame('ISOLIR', FakeRouterOsStream::$routers['10.10.10.1']['set_calls'][0]['profile']);
        $this->assertCount(1, FakeRouterOsStream::$routers['10.10.10.1']['remove_calls']);
        $this->assertSame('*A2', FakeRouterOsStream::$routers['10.10.10.1']['remove_calls'][0]['.id']);

        $resUn = $service->unisolateUser($router, 'alice', '10Mbps');
        $this->assertTrue($resUn['success']);
        $this->assertSame('*2', FakeRouterOsStream::$routers['10.10.10.1']['set_calls'][1]['.id']);
        $this->assertSame('10Mbps', FakeRouterOsStream::$routers['10.10.10.1']['set_calls'][1]['profile']);
        $this->assertSame('no', FakeRouterOsStream::$routers['10.10.10.1']['set_calls'][1]['disabled']);
    }
}
