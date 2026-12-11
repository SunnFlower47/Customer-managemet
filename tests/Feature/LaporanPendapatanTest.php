<?php

namespace Tests\Feature;

use App\Models\Paket;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\Penagih;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LaporanPendapatanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_admin_can_view_laporan_pendapatan_without_undefined_user_error(): void
    {
        $perm = Permission::firstOrCreate(['name' => 'view-laporan-pendapatan', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);

        $admin = User::factory()->create(['role' => 'admin']);
        $admin->assignRole($role);

        $paket = Paket::create(['nama_paket' => '10Mbps', 'harga' => 150000, 'aktif' => true]);
        $penagih = Penagih::create(['nama' => 'Penagih A', 'email' => 'pa@isp.test', 'no_hp' => '08120001', 'aktif' => true]);
        $pelanggan = Pelanggan::create([
            'nama' => 'Pelanggan A',
            'pppoe' => 'pela@isp',
            'alamat' => 'Jl. A',
            'no_hp' => '08120002',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->subMonth(),
            'tanggal_pembayaran' => 1,
            'penagih_id' => $penagih->id,
            'status' => 'aktif',
        ]);

        Pembayaran::create([
            'kode_pembayaran' => 'PAY2026120001',
            'pelanggan_id' => $pelanggan->id,
            'paket_id' => $paket->id,
            'nama_paket' => '10Mbps',
            'harga_paket' => 150000,
            'bulan_tagihan' => 12,
            'tahun_tagihan' => 2026,
            'jumlah' => 150000,
            'status' => 'lunas',
            'tanggal_bayar' => now(),
            'penagih_id' => $penagih->id,
        ]);

        $this->actingAs($admin)
            ->get(route('laporan.pendapatan'))
            ->assertOk()
            ->assertViewHas('chartData');
    }

    public function test_penagih_only_sees_own_scoped_payments_in_laporan_pendapatan(): void
    {
        $perm = Permission::firstOrCreate(['name' => 'view-laporan-pendapatan', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'penagih', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);

        $penagihUser = User::factory()->create(['role' => 'penagih']);
        $penagihUser->assignRole($role);

        $ownPenagih = Penagih::create([
            'nama' => 'Penagih Sendiri',
            'email' => 'own@isp.test',
            'no_hp' => '08120010',
            'user_id' => $penagihUser->id,
            'aktif' => true,
        ]);
        $otherPenagih = Penagih::create([
            'nama' => 'Penagih Lain',
            'email' => 'other@isp.test',
            'no_hp' => '08120011',
            'aktif' => true,
        ]);

        $paket = Paket::create(['nama_paket' => '20Mbps', 'harga' => 200000, 'aktif' => true]);

        $p1 = Pelanggan::create([
            'nama' => 'Pelanggan Own',
            'pppoe' => 'own@isp',
            'alamat' => 'Jl. 1',
            'no_hp' => '08120012',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->subMonth(),
            'tanggal_pembayaran' => 1,
            'penagih_id' => $ownPenagih->id,
            'status' => 'aktif',
        ]);
        $p2 = Pelanggan::create([
            'nama' => 'Pelanggan Other',
            'pppoe' => 'other@isp',
            'alamat' => 'Jl. 2',
            'no_hp' => '08120013',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->subMonth(),
            'tanggal_pembayaran' => 1,
            'penagih_id' => $otherPenagih->id,
            'status' => 'aktif',
        ]);

        Pembayaran::create([
            'kode_pembayaran' => 'PAY2026120010',
            'pelanggan_id' => $p1->id,
            'paket_id' => $paket->id,
            'nama_paket' => '20Mbps',
            'harga_paket' => 200000,
            'bulan_tagihan' => 12,
            'tahun_tagihan' => 2026,
            'jumlah' => 200000,
            'status' => 'lunas',
            'tanggal_bayar' => now(),
            'penagih_id' => $ownPenagih->id,
        ]);
        Pembayaran::create([
            'kode_pembayaran' => 'PAY2026120011',
            'pelanggan_id' => $p2->id,
            'paket_id' => $paket->id,
            'nama_paket' => '20Mbps',
            'harga_paket' => 200000,
            'bulan_tagihan' => 12,
            'tahun_tagihan' => 2026,
            'jumlah' => 200000,
            'status' => 'lunas',
            'tanggal_bayar' => now(),
            'penagih_id' => $otherPenagih->id,
        ]);

        $response = $this->actingAs($penagihUser)
            ->get(route('laporan.pendapatan', ['tahun' => 2026]))
            ->assertOk();

        $chartData = $response->viewData('chartData');
        $december = collect($chartData)->firstWhere('month', 'Dec');
        $this->assertEquals(200000.0, (float) ($december['amount'] ?? 0));
    }
}
