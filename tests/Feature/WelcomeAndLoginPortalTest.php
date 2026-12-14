<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PortalServerHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class WelcomeAndLoginPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_welcome_page_displays_both_portal_login_options(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Pilih Server Portal')
            ->assertSee('andrinet.id')
            ->assertSee('serverbaruandri.online')
            ->assertSee('https://andrinet.id/login')
            ->assertSee('https://serverbaruandri.online/login');
    }

    public function test_portal_server_helper_marks_active_host_correctly(): void
    {
        $fromPrimary = PortalServerHelper::resolveServers('andrinet.id');
        $this->assertTrue($fromPrimary['is_known_server']);
        $this->assertSame('andrinet.id', $fromPrimary['active_server']['host']);

        $fromSecondary = PortalServerHelper::resolveServers('www.serverbaruandri.online');
        $this->assertTrue($fromSecondary['is_known_server']);
        $this->assertSame('serverbaruandri.online', $fromSecondary['active_server']['host']);

        $fromLocal = PortalServerHelper::resolveServers('127.0.0.1');
        $this->assertFalse($fromLocal['is_known_server']);
        $this->assertNull($fromLocal['active_server']);
    }

    public function test_login_page_shows_server_switcher_and_authenticates_user(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Server Portal Tujuan')
            ->assertSee('andrinet.id')
            ->assertSee('serverbaruandri.online');

        $loginCred = TestCredentials::value('portal-login');
        $user = User::factory()->create([
            'email' => 'admin@andrinet.id',
            'password' => Hash::make($loginCred),
        ]);

        $this->post('/login', [
            'email' => 'admin@andrinet.id',
            'password' => $loginCred,
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }
}
