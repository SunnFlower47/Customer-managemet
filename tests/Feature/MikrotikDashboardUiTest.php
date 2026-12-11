<?php

namespace Tests\Feature;

use App\Models\Mikrotik;
use App\Models\MikrotikPppoeUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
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

        $router = Mikrotik::create([
            'nama' => 'Router Core Pusat',
            'ip_address' => '103.10.20.30',
            'port' => 8729,
            'use_ssl' => true,
            'ssl_verify' => false,
            'isolir_profile' => 'ISOLIR_BILLING',
            'routeros_version' => 'v7.1+',
            'username' => 'billing_bot',
            'password' => 'SuperSecretRouterPass!',
            'location' => 'POP Utama',
            'connection_status' => 'online',
        ]);

        MikrotikPppoeUser::create([
            'mikrotik_id' => $router->id,
            'username' => 'pelanggan_alpha',
            'password' => 'PppoeSecretPass999',
            'profile' => 'PAKET-10M',
            'remote_address' => '10.20.30.40',
            'is_active' => true,
        ]);

        MikrotikPppoeUser::create([
            'mikrotik_id' => $router->id,
            'username' => 'pelanggan_beta',
            'password' => 'PppoeSecretPass888',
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
            ->assertDontSee('PppoeSecretPass999')
            ->assertDontSee('SuperSecretRouterPass!');
    }
}
