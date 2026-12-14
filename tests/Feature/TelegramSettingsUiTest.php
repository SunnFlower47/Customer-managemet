<?php

namespace Tests\Feature;

use App\Events\OnuAlertTriggered;
use App\Models\Mikrotik;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\Paket;
use App\Models\Pelanggan;
use App\Models\User;
use App\Services\MikrotikService;
use App\Services\TelegramSettingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Support\TestCredentials;
use Tests\TestCase;

class TelegramSettingsUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_view_telegram_tab_without_exposing_bot_token_and_non_admin_is_blocked(): void
    {
        $botTok = TestCredentials::botToken('100010', 'ui-hidden');
        $whSec = TestCredentials::value('wh-hidden');
        config([
            'telegram.bot_token' => $botTok,
            'telegram.webhook_secret' => $whSec,
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'aktif' => true]);
        $admin->assignRole('admin');
        $admin->telegram_chat_id = '900111';
        $admin->save();

        $operator = User::factory()->create(['role' => 'operator', 'aktif' => true]);
        $operator->assignRole('operator');

        $response = $this->actingAs($admin)->get('/settings?tab=telegram');
        $response->assertStatus(200);
        $response->assertSee('Pengaturan Operasional & Notifikasi Telegram', false);
        $response->assertSee('TELEGRAM_BOT_TOKEN: Terpasang');
        $response->assertSee('900111');
        $response->assertDontSee($botTok);
        $response->assertDontSee($whSec);

        // Operator without manage-company-profile cannot save settings
        $this->actingAs($operator)
            ->put('/settings/telegram', ['mode' => 'polling'])
            ->assertStatus(403);
    }

    public function test_saving_telegram_settings_via_ui_overrides_defaults_for_alerts_and_health_check(): void
    {
        config([
            'telegram.bot_token' => TestCredentials::botToken('100011', 'ui-alerts'),
            'telegram.retries' => 0,
        ]);

        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            if (str_contains($req->url(), '/sendMessage')) {
                $sent[] = $req->data()['text'];
            }
            return Http::response(['ok' => true], 200);
        });

        $admin = User::factory()->create(['role' => 'admin', 'aktif' => true]);
        $admin->assignRole('admin');
        $admin->telegram_chat_id = '900222';
        $admin->save();

        // Save via UI: set mikrotik_down_consecutive_failures = 1 and disable notify_onu_alerts
        $this->actingAs($admin)
            ->put('/settings/telegram', [
                'is_enabled' => '1',
                'mode' => 'polling',
                'alert_cooldown_seconds' => 120,
                'alert_anti_flap_polls' => 1,
                'alert_anti_flap_minutes' => 0,
                'mikrotik_down_consecutive_failures' => 1,
                'mass_outage_threshold' => 4,
                'mass_outage_window_seconds' => 180,
                'action_rate_limit_per_hour' => 15,
                'confirmation_ttl_seconds' => 90,
                'link_token_ttl_minutes' => 15,
                // notify_onu_alerts intentionally unchecked!
                'notify_olt_alerts' => '1',
                'notify_mikrotik_health' => '1',
                'notify_payment_proof' => '1',
                'notify_overdue_summary' => '1',
                'notify_isolir_events' => '1',
            ])
            ->assertRedirect(route('settings.index', ['tab' => 'telegram']));

        $this->assertDatabaseHas('telegram_settings', [
            'mode' => 'polling',
            'mikrotik_down_consecutive_failures' => 1,
            'notify_onu_alerts' => false,
        ]);

        $service = app(TelegramSettingService::class);
        $this->assertSame('polling', $service->get('mode'));
        $this->assertFalse($service->isCategoryEnabled('notify_onu_alerts'));

        // Dispatch ONU LOS event -> suppressed because notify_onu_alerts is disabled in UI
        [$olt, $odp, $pelanggan] = $this->createOltContext();
        $onu = Onu::create([
            'olt_id' => $olt->id,
            'odp_id' => $odp->id,
            'pelanggan_id' => $pelanggan->id,
            'serial_number' => 'ZTEGUI0001',
            'card' => 1,
            'port' => 1,
            'onu_id' => 1,
            'status' => 'los',
        ]);
        OnuAlertTriggered::dispatch($onu, 'los', 'online', 'los');
        $this->assertCount(0, $sent);

        // MikroTik health with UI setting mikrotik_down_consecutive_failures = 1 sends on first fail
        Mikrotik::create([
            'nama' => 'UI-Router',
            'ip_address' => '10.99.0.1',
            'port' => 8728,
            'username' => 'admin',
            'password' => TestCredentials::value('ui-router'),
            'is_active' => true,
            'connection_status' => 'online',
        ]);
        $mock = Mockery::mock(MikrotikService::class);
        $mock->shouldReceive('testConnection')->once()->andReturn(['success' => false, 'message' => 'Timeout']);
        $this->app->instance(MikrotikService::class, $mock);

        $this->artisan('mikrotik:health')->assertExitCode(0);
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('UI-Router', $sent[0]);
    }

    public function test_admin_can_test_bot_manage_webhook_and_unlink_user_from_settings_ui(): void
    {
        $whEnvSec = TestCredentials::value('wh-env');
        config([
            'telegram.bot_token' => TestCredentials::botToken('100012', 'ui-wh'),
            'telegram.webhook_secret' => $whEnvSec,
        ]);

        Http::fake([
            '*/getMe' => Http::response([
                'ok' => true,
                'result' => ['id' => 123, 'first_name' => 'ISP Monitor', 'username' => 'isp_monitor_bot'],
            ], 200),
            '*/setWebhook' => Http::response(['ok' => true, 'result' => true], 200),
            '*/deleteWebhook' => Http::response(['ok' => true, 'result' => true], 200),
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'aktif' => true]);
        $admin->assignRole('admin');

        $operator = User::factory()->create(['role' => 'operator', 'aktif' => true]);
        $operator->telegram_chat_id = '777888';
        $operator->save();

        $this->actingAs($admin)
            ->post('/settings/telegram/test')
            ->assertRedirect(route('settings.index', ['tab' => 'telegram']))
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->post('/settings/telegram/webhook/sync')
            ->assertRedirect(route('settings.index', ['tab' => 'telegram']))
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->post('/settings/telegram/webhook/delete')
            ->assertRedirect(route('settings.index', ['tab' => 'telegram']))
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->delete("/settings/telegram/linked-users/{$operator->id}")
            ->assertRedirect(route('settings.index', ['tab' => 'telegram']))
            ->assertSessionHas('success');

        $this->assertNull($operator->fresh()->telegram_chat_id);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/setWebhook') && ($req->data()['secret_token'] ?? '') === $whEnvSec);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/deleteWebhook'));
    }

    public function test_settings_page_does_not_crash_when_telegram_migrations_have_not_run(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'aktif' => true]);
        $admin->assignRole('admin');

        Schema::dropIfExists('telegram_settings');
        Schema::dropIfExists('telegram_link_tokens');
        Schema::table('users', function ($table) {
            $table->dropUnique(['telegram_chat_id']);
            $table->dropColumn(['telegram_chat_id', 'telegram_linked_at']);
        });

        $response = $this->actingAs($admin)->get('/settings?tab=telegram');
        $response->assertStatus(200);
        $response->assertSee('Migrasi Database Telegram Belum Dijalankan');

        $this->actingAs($admin)
            ->post('/telegram/link-code')
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->put('/settings/telegram', [
                'mode' => 'polling',
                'alert_cooldown_seconds' => 300,
                'alert_anti_flap_polls' => 2,
                'alert_anti_flap_minutes' => 0,
                'mikrotik_down_consecutive_failures' => 3,
                'mass_outage_threshold' => 3,
                'mass_outage_window_seconds' => 120,
                'action_rate_limit_per_hour' => 20,
                'confirmation_ttl_seconds' => 60,
                'link_token_ttl_minutes' => 10,
            ])
            ->assertRedirect(route('settings.index', ['tab' => 'telegram']))
            ->assertSessionHas('error');
    }

    protected function createOltContext(): array
    {
        $paket = Paket::create([
            'nama_paket' => 'Paket UI',
            'kecepatan' => '10 Mbps',
            'harga' => 150000,
            'aktif' => true,
        ]);

        $olt = Olt::create([
            'kode_olt' => 'OLT-UI',
            'nama' => 'OLT UI',
            'vendor' => 'ZTE',
            'model' => 'C320',
            'ip_address' => '127.0.0.1',
            'status' => 'online',
            'is_active' => true,
        ]);

        $odc = Odc::create(['kode_odc' => 'ODC-UI', 'nama' => 'ODC UI', 'status' => 'aktif']);
        $odp = Odp::create([
            'kode_odp' => 'ODP-UI',
            'nama' => 'ODP UI',
            'odc_id' => $odc->id,
            'latitude' => -6.5,
            'longitude' => 107.5,
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        $pelanggan = Pelanggan::create([
            'nama' => 'Cust UI',
            'pppoe' => 'custui@isp',
            'alamat' => 'Jl UI',
            'no_hp' => '08123456700',
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->subMonth(),
            'tanggal_pembayaran' => 10,
            'status' => 'aktif',
            'odp_id' => $odp->id,
        ]);

        return [$olt, $odp, $pelanggan];
    }
}
