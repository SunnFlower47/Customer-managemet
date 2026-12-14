<?php

namespace Tests\Feature;

use App\Models\Mikrotik;
use App\Models\MikrotikPppoeUser;
use App\Models\Paket;
use App\Models\Pelanggan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class MikrotikDashboardUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mikrotik_dashboard_create_and_show_render_rich_metrics_guide_and_hide_pppoe_passwords(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('view-mikrotik', 'web');
        Permission::findOrCreate('manage-mikrotik', 'web');

        $admin = User::factory()->create(['role' => 'admin']);
        $admin->givePermissionTo(['view-mikrotik', 'manage-mikrotik']);

        $routerPass = TestCredentials::value('router-ui');
        $pppoePassA = TestCredentials::value('pppoe-alpha');
        $pppoePassB = TestCredentials::value('pppoe-beta');

        $router = Mikrotik::create([
            'nama' => 'Router Core Pusat',
            'ip_address' => '103.10.20.30',
            'port' => 8729,
            'use_ssl' => true,
            'ssl_verify' => false,
            'isolir_profile' => 'ISOLIR_BILLING',
            'routeros_version' => 'v7.1+',
            'username' => 'billing_bot',
            'password' => $routerPass,
            'location' => 'POP Utama',
            'connection_status' => 'online',
        ]);

        MikrotikPppoeUser::create([
            'mikrotik_id' => $router->id,
            'username' => 'pelanggan_alpha',
            'password' => $pppoePassA,
            'profile' => 'PAKET-10M',
            'remote_address' => '10.20.30.40',
            'is_active' => true,
        ]);

        MikrotikPppoeUser::create([
            'mikrotik_id' => $router->id,
            'username' => 'pelanggan_beta',
            'password' => $pppoePassB,
            'profile' => 'PAKET-20M',
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('mikrotik.index'))
            ->assertOk()
            ->assertSee('Dashboard MikroTik')
            ->assertSee('Router Core Pusat')
            ->assertSee('API-SSL')
            ->assertSee('ISOLIR_BILLING')
            ->assertSee('PAKET-10M')
            ->assertSee('Panduan Lengkap Integrasi');

        $this->actingAs($admin)
            ->get(route('mikrotik.create'))
            ->assertOk()
            ->assertSee('Identitas Router MikroTik')
            ->assertSee('Gunakan API-SSL (TLS Port 8729)')
            ->assertSee('Nama Profile Isolir');

        $this->actingAs($admin)
            ->get(route('mikrotik.show', ['mikrotik' => $router->id, 'filter' => 'active']))
            ->assertOk()
            ->assertSee('pelanggan_alpha')
            ->assertDontSee('pelanggan_beta')
            ->assertDontSee($pppoePassA)
            ->assertDontSee($routerPass);
    }

    public function test_create_customer_from_pppoe_prefills_form_and_auto_links_on_store(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('manage-mikrotik', 'web');
        Permission::findOrCreate('create-pelanggan', 'web');
        Permission::findOrCreate('view-pelanggan', 'web');

        $admin = User::factory()->create(['role' => 'admin']);
        $admin->givePermissionTo(['manage-mikrotik', 'create-pelanggan', 'view-pelanggan']);

        $paket = Paket::create([
            'nama_paket' => 'PAKET 10 MBPS',
            'harga' => 165000,
            'aktif' => true,
        ]);

        $router = Mikrotik::create([
            'nama' => 'Router Utama',
            'ip_address' => '10.1.1.1',
            'port' => 8729,
            'use_ssl' => true,
            'username' => 'api_bot',
            'password' => TestCredentials::value('mt-1'),
        ]);

        $pppoeUser = MikrotikPppoeUser::create([
            'mikrotik_id' => $router->id,
            'username' => 'andi_ciater@net',
            'password' => TestCredentials::value('pppoe-andi'),
            'profile' => 'PAKET-10M',
            'remote_address' => '10.10.1.55',
            'is_active' => true,
        ]);

        $redirect = $this->actingAs($admin)
            ->get(route('mikrotik.create-customer', $pppoeUser->id))
            ->assertRedirect();

        $createRes = $this->actingAs($admin)->get($redirect->headers->get('Location'));
        $createRes->assertOk()
            ->assertSee('value="andi_ciater@net"', false)
            ->assertSee('name="pppoe_user_id"', false)
            ->assertSee('Menambahkan Pelanggan dari PPPoE MikroTik');

        $this->actingAs($admin)
            ->post(route('pelanggans.store'), [
                'nama' => 'Andi Ciater',
                'pppoe' => 'andi_ciater@net',
                'alamat' => 'Kp Ciater No 5',
                'no_hp' => '081234567899',
                'paket_id' => $paket->id,
                'tanggal_mulai' => now()->toDateString(),
                'tanggal_pembayaran' => 10,
                'status' => 'aktif',
                'mikrotik_id' => $router->id,
                'pppoe_user_id' => $pppoeUser->id,
            ])
            ->assertRedirect();

        $pelanggan = Pelanggan::where('pppoe', 'andi_ciater@net')->firstOrFail();
        $this->assertSame($router->id, $pelanggan->mikrotik_id);
        $this->assertSame($pelanggan->id, $pppoeUser->fresh()->pelanggan_id);
    }

    public function test_link_customer_fixes_pppoe_typo_and_blocks_duplicate_conflict(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('view-mikrotik', 'web');
        Permission::findOrCreate('manage-mikrotik', 'web');

        $admin = User::factory()->create(['role' => 'admin']);
        $admin->givePermissionTo(['view-mikrotik', 'manage-mikrotik']);

        $paket = Paket::create([
            'nama_paket' => 'PAKET 15 MBPS',
            'harga' => 200000,
            'aktif' => true,
        ]);

        $router = Mikrotik::create([
            'nama' => 'Router POP 2',
            'ip_address' => '10.2.2.2',
            'port' => 8729,
            'use_ssl' => true,
            'username' => 'api_bot',
            'password' => TestCredentials::value('mt-2'),
        ]);

        // Customer has a typo in DB: "budi_typoo@net" instead of "budi_benar@net"
        $pelangganTypo = Pelanggan::create([
            'nama' => 'Budi Typo',
            'pppoe' => 'budi_typoo@net',
            'alamat' => 'Jl Cibatu',
            'no_hp' => '081111222333',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_pembayaran' => 5,
            'status' => 'aktif',
        ]);

        $pppoeUser = MikrotikPppoeUser::create([
            'mikrotik_id' => $router->id,
            'username' => 'budi_benar@net',
            'password' => TestCredentials::value('pppoe-budi'),
            'profile' => 'PAKET-15M',
            'is_active' => true,
        ]);

        // Unmapped page displays link button
        $this->actingAs($admin)
            ->get(route('mikrotik.unmapped', $router->id))
            ->assertOk()
            ->assertSee('budi_benar@net')
            ->assertSee('Tautkan Pelanggan');

        // Link & auto-fix typo in pelanggan.pppoe
        $this->actingAs($admin)
            ->post(route('mikrotik.link-customer', $pppoeUser->id), [
                'pelanggan_id' => $pelangganTypo->id,
                'update_pppoe' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('budi_benar@net', $pelangganTypo->fresh()->pppoe);
        $this->assertSame($router->id, $pelangganTypo->fresh()->mikrotik_id);
        $this->assertSame($pelangganTypo->id, $pppoeUser->fresh()->pelanggan_id);

        // Conflict guard: linking another PPPoE with username already owned by another customer must fail
        $otherCustomer = Pelanggan::create([
            'nama' => 'Pelanggan Lain',
            'pppoe' => 'pelanggan_lain@net',
            'alamat' => 'Jl Lain',
            'no_hp' => '089999888777',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_pembayaran' => 10,
            'status' => 'aktif',
        ]);

        $router2 = Mikrotik::create([
            'nama' => 'Router POP 3',
            'ip_address' => '10.3.3.3',
            'port' => 8729,
            'use_ssl' => true,
            'username' => 'api_bot',
            'password' => TestCredentials::value('mt-3'),
        ]);

        $pppoeConflict = MikrotikPppoeUser::create([
            'mikrotik_id' => $router2->id,
            'username' => 'budi_benar@net',
            'password' => TestCredentials::value('pppoe-conf'),
            'profile' => 'PAKET-15M',
        ]);

        $this->actingAs($admin)
            ->post(route('mikrotik.link-customer', $pppoeConflict->id), [
                'pelanggan_id' => $otherCustomer->id,
                'update_pppoe' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('pelanggan_lain@net', $otherCustomer->fresh()->pppoe);
    }
}
