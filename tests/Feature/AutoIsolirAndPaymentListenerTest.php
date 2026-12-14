<?php

namespace Tests\Feature;

use App\Events\AutoIsolirLimitExceeded;
use App\Models\Mikrotik;
use App\Models\Paket;
use App\Models\PaymentProof;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\Penagih;
use App\Models\User;
use App\Services\IsolirService;
use App\Services\MikrotikService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeRouterOsStream;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class AutoIsolirAndPaymentListenerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        FakeRouterOsStream::register();
        FakeRouterOsStream::reset();
        Carbon::setTestNow(Carbon::create(2026, 12, 11, 10, 0, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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

    private function seedOverdueCustomer(string $pppoe, int $dueDay, int $month = 12, int $year = 2026, string $status = 'aktif', ?Mikrotik $router = null): array
    {
        $paket = Paket::firstOrCreate(['nama_paket' => '10Mbps'], ['harga' => 150000, 'aktif' => true]);
        $penagih = Penagih::firstOrCreate(
            ['email' => 'kolektor@test.local'],
            ['nama' => 'Kolektor', 'no_hp' => '081234567890', 'aktif' => true]
        );
        $router ??= Mikrotik::firstOrCreate(
            ['ip_address' => '10.70.0.1'],
            ['nama' => 'Router Auto', 'port' => 8728, 'username' => 'admin', 'password' => TestCredentials::value('auto'), 'isolir_profile' => 'ISOLIR']
        );

        $pelanggan = Pelanggan::create([
            'nama' => "Pelanggan {$pppoe}",
            'pppoe' => $pppoe,
            'alamat' => 'Jl. Raya',
            'no_hp' => '081234567899',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->subMonths(2),
            'tanggal_pembayaran' => $dueDay,
            'penagih_id' => $penagih->id,
            'status' => $status,
            'mikrotik_id' => $router->id,
        ]);

        $bill = Pembayaran::create([
            'kode_pembayaran' => 'PAY' . uniqid(),
            'pelanggan_id' => $pelanggan->id,
            'paket_id' => $paket->id,
            'nama_paket' => $paket->nama_paket,
            'harga_paket' => $paket->harga,
            'bulan_tagihan' => $month,
            'tahun_tagihan' => $year,
            'jumlah' => $paket->harga,
            'status' => 'belum_bayar',
            'penagih_id' => $penagih->id,
        ]);

        return [$router, $pelanggan, $bill];
    }

    public function test_auto_isolir_defaults_to_disabled_and_dry_run(): void
    {
        $this->bindFakeMikrotikService();
        [$router, $pelanggan] = $this->seedOverdueCustomer('overdue01@isp', 5); // due Dec 5 + 3 grace = Dec 8 (< Dec 11)

        FakeRouterOsStream::configureRouter('10.70.0.1', [
            'secrets' => [['.id' => '*1', 'name' => 'overdue01@isp', 'profile' => '10Mbps', 'disabled' => 'false']],
            'actives' => [],
        ]);

        // Config defaults: auto_enabled = false, dry_run = true
        Artisan::call('billing:auto-isolir');

        $this->assertSame('aktif', $pelanggan->fresh()->status);
        $this->assertEmpty(FakeRouterOsStream::$routers['10.70.0.1']['set_calls']);
    }

    public function test_auto_isolir_executes_only_past_due_plus_grace_when_enabled(): void
    {
        config([
            'mikrotik.isolir.auto_enabled' => true,
            'mikrotik.isolir.dry_run' => false,
            'mikrotik.isolir.grace_days' => 3,
            'mikrotik.isolir.max_per_run' => 20,
        ]);
        $this->bindFakeMikrotikService();

        [$router, $overdue] = $this->seedOverdueCustomer('due5@isp', 5); // Dec 5 + 3 = Dec 8 -> overdue on Dec 11
        [, $withinGrace] = $this->seedOverdueCustomer('due9@isp', 9, 12, 2026, 'aktif', $router); // Dec 9 + 3 = Dec 12 -> NOT overdue on Dec 11

        FakeRouterOsStream::configureRouter('10.70.0.1', [
            'secrets' => [
                ['.id' => '*1', 'name' => 'due5@isp', 'profile' => '10Mbps', 'disabled' => 'false'],
                ['.id' => '*2', 'name' => 'due9@isp', 'profile' => '10Mbps', 'disabled' => 'false'],
            ],
            'actives' => [],
        ]);

        Artisan::call('billing:auto-isolir', ['--execute' => true]);

        $this->assertSame('isolir', $overdue->fresh()->status);
        $this->assertSame('aktif', $withinGrace->fresh()->status);
    }

    public function test_auto_isolir_aborts_and_dispatches_alert_when_candidates_exceed_max_per_run(): void
    {
        Event::fake([AutoIsolirLimitExceeded::class]);
        config([
            'mikrotik.isolir.auto_enabled' => true,
            'mikrotik.isolir.dry_run' => false,
            'mikrotik.isolir.grace_days' => 3,
            'mikrotik.isolir.max_per_run' => 2,
        ]);
        $this->bindFakeMikrotikService();

        [$router, $p1] = $this->seedOverdueCustomer('cap1@isp', 1);
        [, $p2] = $this->seedOverdueCustomer('cap2@isp', 2, 12, 2026, 'aktif', $router);
        [, $p3] = $this->seedOverdueCustomer('cap3@isp', 3, 12, 2026, 'aktif', $router);

        FakeRouterOsStream::configureRouter('10.70.0.1', [
            'secrets' => [
                ['.id' => '*1', 'name' => 'cap1@isp', 'profile' => '10Mbps', 'disabled' => 'false'],
                ['.id' => '*2', 'name' => 'cap2@isp', 'profile' => '10Mbps', 'disabled' => 'false'],
                ['.id' => '*3', 'name' => 'cap3@isp', 'profile' => '10Mbps', 'disabled' => 'false'],
            ],
        ]);

        $exitCode = Artisan::call('billing:auto-isolir', ['--execute' => true]);

        $this->assertSame(1, $exitCode);
        // NONE of them should be isolated
        $this->assertSame('aktif', $p1->fresh()->status);
        $this->assertSame('aktif', $p2->fresh()->status);
        $this->assertSame('aktif', $p3->fresh()->status);
        $this->assertEmpty(FakeRouterOsStream::$routers['10.70.0.1']['set_calls']);

        Event::assertDispatched(AutoIsolirLimitExceeded::class, function ($e) {
            return $e->candidateCount === 3 && $e->maxPerRun === 2;
        });
        $this->assertDatabaseHas('audit_trails', ['event' => 'auto_isolir_limit_exceeded']);
    }

    public function test_payment_mark_paid_unisolates_customer_only_when_no_other_overdue_bills_remain(): void
    {
        config(['mikrotik.isolir.grace_days' => 3]);
        $this->bindFakeMikrotikService();

        Permission::firstOrCreate(['name' => 'update-status-pembayaran', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'verify-payment-proof', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->givePermissionTo(['update-status-pembayaran', 'verify-payment-proof']);
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->assignRole($role);

        [$router, $pelanggan, $billNov] = $this->seedOverdueCustomer('paycheck@isp', 5, 11, 2026);
        $billDec = Pembayaran::create([
            'kode_pembayaran' => 'PAYDEC01',
            'pelanggan_id' => $pelanggan->id,
            'paket_id' => $pelanggan->paket_id,
            'nama_paket' => '10Mbps',
            'harga_paket' => 150000,
            'bulan_tagihan' => 12,
            'tahun_tagihan' => 2026,
            'jumlah' => 150000,
            'status' => 'belum_bayar',
            'penagih_id' => $pelanggan->penagih_id,
        ]);

        FakeRouterOsStream::configureRouter('10.70.0.1', [
            'secrets' => [
                ['.id' => '*50', 'name' => 'paycheck@isp', 'profile' => 'PAKET_ORI', 'disabled' => 'false'],
            ],
            'actives' => [],
        ]);

        // Isolate first
        app(IsolirService::class)->isolate($pelanggan, 'Tunggakan', $admin);
        $this->assertSame('isolir', $pelanggan->fresh()->status);

        // Pay November bill via PembayaranController::markPaid -> December bill is STILL overdue -> MUST STAY ISOLIR!
        $this->actingAs($admin)->patch(route('pembayarans.mark-paid', $billNov))->assertRedirect();
        $this->assertSame('isolir', $pelanggan->fresh()->status, 'Masih ada tagihan Desember lewat jatuh tempo, tidak boleh un-isolir');

        // Verify December bill via AdminPaymentProofController::verify -> no overdue bills left -> AUTO UNISOLIR & restore PAKET_ORI!
        $proof = PaymentProof::create([
            'pembayaran_id' => $billDec->id,
            'pelanggan_id' => $pelanggan->id,
            'file_path' => 'proofs/dummy.jpg',
            'file_name' => 'dummy.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'submission_method' => 'website_upload',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)->put(route('admin.payment-proofs.verify', $proof), [
            'admin_notes' => 'Valid',
        ])->assertRedirect();

        $this->assertSame('aktif', $pelanggan->fresh()->status);
        $lastSet = end(FakeRouterOsStream::$routers['10.70.0.1']['set_calls']);
        $this->assertSame('PAKET_ORI', $lastSet['profile']);
        $this->assertSame('no', $lastSet['disabled']);
    }

    public function test_payment_api_verify_payment_also_triggers_unisolir(): void
    {
        config(['mikrotik.isolir.grace_days' => 3, 'api.valid_keys' => ['gw-key']]);
        $this->bindFakeMikrotikService();

        [$router, $pelanggan, $bill] = $this->seedOverdueCustomer('gwuser@isp', 5, 12, 2026);

        FakeRouterOsStream::configureRouter('10.70.0.1', [
            'secrets' => [
                ['.id' => '*51', 'name' => 'gwuser@isp', 'profile' => 'PAKET_GW', 'disabled' => 'false'],
            ],
            'actives' => [],
        ]);

        app(IsolirService::class)->isolate($pelanggan, 'Tunggakan');
        $this->assertSame('isolir', $pelanggan->fresh()->status);

        $controller = new \App\Http\Controllers\Api\PaymentController();
        $req = \Illuminate\Http\Request::create('/api/v1/payment/verify', 'POST', [
            'kode_pembayaran' => $bill->kode_pembayaran,
            'amount' => $bill->harga_paket,
            'payment_method' => 'VA',
        ]);
        $res = $controller->verifyPayment($req);

        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame('aktif', $pelanggan->fresh()->status);
        $lastSet = end(FakeRouterOsStream::$routers['10.70.0.1']['set_calls']);
        $this->assertSame('PAKET_GW', $lastSet['profile']);
    }
}
