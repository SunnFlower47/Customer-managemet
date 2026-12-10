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

class Bug7PaymentStatusEnumTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function createCustomerWithBill(): array
    {
        $paket = Paket::create([
            'nama_paket' => '10Mbps',
            'harga' => 150000,
            'aktif' => true,
        ]);
        $penagih = Penagih::create([
            'nama' => 'Kolektor',
            'email' => 'kolektor@test.local',
            'no_hp' => '081234567890',
            'aktif' => true,
        ]);
        $pelanggan = Pelanggan::create([
            'nama' => 'Budi',
            'pppoe' => 'budi@isp',
            'alamat' => 'Jl. Merdeka',
            'no_hp' => '081234567891',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->subMonth(),
            'tanggal_pembayaran' => 1,
            'penagih_id' => $penagih->id,
            'status' => 'aktif',
        ]);
        $bill = Pembayaran::create([
            'kode_pembayaran' => 'PAY2026120001',
            'pelanggan_id' => $pelanggan->id,
            'paket_id' => $paket->id,
            'nama_paket' => '10Mbps',
            'harga_paket' => 150000,
            'bulan_tagihan' => 12,
            'tahun_tagihan' => 2026,
            'jumlah' => 150000,
            'status' => 'belum_bayar',
            'penagih_id' => $penagih->id,
        ]);

        return [$pelanggan, $bill];
    }

    public function test_whatsapp_bulk_reminders_matches_belum_bayar_bills(): void
    {
        config(['api.valid_keys' => ['test-api-key-123']]);

        $this->createCustomerWithBill();

        $controller = new \App\Http\Controllers\Api\WhatsAppController();
        $request = \Illuminate\Http\Request::create('/api/v1/whatsapp/send-bulk-reminders', 'POST', [
            'api_key' => 'test-api-key-123',
            'overdue_only' => false,
        ]);

        $res = $controller->sendBulkReminders($request);
        $payload = $res->getData(true);

        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame(1, $payload['data']['total_processed'] ?? null, 'Harus menemukan 1 tagihan dengan status belum_bayar');
    }

    public function test_payment_api_controller_accepts_belum_bayar_and_generates_belum_bayar(): void
    {
        [$pelanggan, $bill] = $this->createCustomerWithBill();
        $bill->update(['status' => 'lunas', 'tanggal_bayar' => now()]);

        $controller = new \App\Http\Controllers\Api\PaymentApiController();

        // Reverting payment status back to belum_bayar via API controller
        $updateReq = \Illuminate\Http\Request::create("/api/v1/payments/{$bill->id}/status", 'PUT', [
            'status' => 'belum_bayar',
            'keterangan' => 'Reopen',
        ]);
        $resUpdate = $controller->updateStatus($updateReq, (string) $bill->id);
        $this->assertSame(200, $resUpdate->getStatusCode(), $resUpdate->getContent());
        $this->assertSame('belum_bayar', $bill->fresh()->status);

        // Generating new payment for next month uses 'belum_bayar'
        $genReq = \Illuminate\Http\Request::create('/api/v1/payments/generate', 'POST', [
            'bulan' => 1,
            'tahun' => 2027,
        ]);
        $resGen = $controller->generatePayments($genReq);
        $this->assertSame(200, $resGen->getStatusCode(), $resGen->getContent());
        $this->assertDatabaseHas('pembayarans', [
            'pelanggan_id' => $pelanggan->id,
            'bulan_tagihan' => 1,
            'tahun_tagihan' => 2027,
            'status' => 'belum_bayar',
        ]);
    }
}
