<?php

namespace Tests\Feature;

use App\Models\IsolirLog;
use App\Models\Mikrotik;
use App\Models\MikrotikPppoeUser;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\Paket;
use App\Models\Pelanggan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class NetworkDemoMockCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_network_mock_seeds_and_cleans_without_touching_real_data(): void
    {
        $paket = Paket::create([
            'nama_paket' => 'Paket Asli 10M',
            'harga' => 150000,
            'aktif' => true,
        ]);

        $realPelanggan = Pelanggan::create([
            'nama' => 'Pelanggan Asli',
            'pppoe' => 'asli@net',
            'alamat' => 'Jl. Asli No. 1',
            'no_hp' => '081234567890',
            'paket_id' => $paket->id,
            'status' => 'aktif',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_pembayaran' => 10,
        ]);

        // Create real data that must NEVER be deleted by --clean
        $realRouter = Mikrotik::create([
            'nama' => 'Router Asli Kantor',
            'ip_address' => '10.0.0.1',
            'port' => 8729,
            'use_ssl' => true,
            'username' => 'real_api',
            'password' => TestCredentials::value('real-mt'),
        ]);

        $realOlt = Olt::create([
            'kode_olt' => 'OLT-ASLI-01',
            'nama' => 'OLT Asli Kantor',
            'ip_address' => '10.0.0.2',
            'port' => 161,
            'vendor' => 'ZTE',
            'model' => 'C320',
            'connection_type' => 'snmp',
        ]);

        // Seed demo data
        $this->artisan('demo:network-mock')->assertExitCode(0);

        $this->assertGreaterThanOrEqual(4, Mikrotik::count());
        $this->assertSame(22, MikrotikPppoeUser::where('username', 'like', 'demo_%')->count());
        $this->assertSame(4, IsolirLog::where('pppoe_username', 'like', 'demo_%')->count());
        $this->assertSame(3, Olt::where('kode_olt', 'like', 'DEMO-OLT-%')->count());
        $this->assertSame(14, Onu::where('serial_number', 'like', 'ZTEGDM%')->count());

        // Clean demo data
        $this->artisan('demo:network-mock', ['--clean' => true])->assertExitCode(0);

        $this->assertSame(0, Mikrotik::withTrashed()->where('nama', 'like', '[DEMO] %')->count());
        $this->assertSame(0, MikrotikPppoeUser::where('username', 'like', 'demo_%')->count());
        $this->assertSame(0, IsolirLog::where('pppoe_username', 'like', 'demo_%')->count());
        $this->assertSame(0, Olt::withTrashed()->where('kode_olt', 'like', 'DEMO-OLT-%')->count());
        $this->assertSame(0, Onu::withTrashed()->where('serial_number', 'like', 'ZTEGDM%')->count());

        // Confirm real data is completely untouched
        $this->assertDatabaseHas('pelanggans', ['id' => $realPelanggan->id, 'nama' => 'Pelanggan Asli']);
        $this->assertDatabaseHas('mikrotiks', ['id' => $realRouter->id, 'nama' => 'Router Asli Kantor']);
        $this->assertDatabaseHas('olts', ['id' => $realOlt->id, 'kode_olt' => 'OLT-ASLI-01']);
    }

    public function test_demo_network_mock_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        try {
            $this->artisan('demo:network-mock')->assertExitCode(1);
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }
}
