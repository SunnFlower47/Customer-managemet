<?php

namespace Tests\Feature;

use App\Models\BillingSetting;
use App\Models\CompanyProfile;
use App\Models\Paket;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\Penagih;
use App\Models\User;
use App\Services\BillingGenerationService;
use App\Services\BillingSettingService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BillingGenerationAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Paket $paket;
    private Penagih $penagih;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        CompanyProfile::create([
            'nama_perusahaan' => 'ISP Test',
            'alamat' => 'Jl. Test',
            'nomor_kontak' => '08123456789',
            'email_support' => 'support@isp.test',
            'payment_code_prefix' => 'ISP',
        ]);

        $this->paket = Paket::create([
            'nama_paket' => '20Mbps Home',
            'harga' => 200000,
            'aktif' => true,
        ]);

        $this->penagih = Penagih::create([
            'nama' => 'Pak Budi',
            'email' => 'budi@isp.test',
            'no_hp' => '081200000001',
            'aktif' => true,
        ]);
    }

    private function createCustomer(array $overrides = []): Pelanggan
    {
        static $seq = 1;
        $num = $seq++;

        return Pelanggan::create(array_merge([
            'nama' => "Pelanggan {$num}",
            'pppoe' => "user{$num}@isp",
            'alamat' => 'Jl. Merdeka',
            'no_hp' => '08129999' . str_pad((string) $num, 4, '0', STR_PAD_LEFT),
            'paket_id' => $this->paket->id,
            'tanggal_mulai' => Carbon::create(2026, 11, 10),
            'tanggal_pembayaran' => 10,
            'penagih_id' => $this->penagih->id,
            'status' => 'aktif',
        ], $overrides));
    }

    public function test_monthly_first_postpaid_default_defers_new_customer_and_is_idempotent(): void
    {
        $existingCustomer = $this->createCustomer([
            'tanggal_mulai' => Carbon::create(2026, 11, 5),
            'tanggal_pembayaran' => 20,
        ]);
        $newCustomer = $this->createCustomer([
            'tanggal_mulai' => Carbon::create(2026, 12, 1),
            'tanggal_pembayaran' => 1,
        ]);

        /** @var BillingGenerationService $service */
        $service = app(BillingGenerationService::class);
        $summary = $service->generateForSchedule(Carbon::create(2026, 12, 1));

        $this->assertSame(1, $summary['generated']);
        $this->assertSame(1, $summary['skipped_new_customer']);

        $bill = Pembayaran::where('pelanggan_id', $existingCustomer->id)->first();
        $this->assertNotNull($bill);
        $this->assertStringStartsWith('ISP20261201', $bill->kode_pembayaran);
        $this->assertSame($this->paket->id, $bill->paket_id);
        $this->assertSame('20Mbps Home', $bill->nama_paket);
        $this->assertEquals(200000.0, (float) $bill->harga_paket);
        $this->assertSame('Pak Budi', $bill->nama_penagih);
        $this->assertSame('belum_bayar', $bill->status);

        $this->assertDatabaseMissing('pembayarans', [
            'pelanggan_id' => $newCustomer->id,
            'bulan_tagihan' => 12,
            'tahun_tagihan' => 2026,
        ]);

        // Second run is idempotent
        $second = $service->generateForSchedule(Carbon::create(2026, 12, 2));
        $this->assertSame(0, $second['generated']);
        $this->assertSame(1, $second['skipped_existing']);
    }

    public function test_prepaid_new_customer_with_cutoff_day_only_bills_on_or_before_cutoff(): void
    {
        app(BillingSettingService::class)->save([
            'auto_generate_enabled' => true,
            'generation_mode' => BillingSettingService::MODE_MONTHLY_FIRST,
            'monthly_generate_day' => 1,
            'bill_new_customer_immediately' => true,
            'new_customer_cutoff_day' => 20,
            'include_bayar_double' => true,
        ]);

        $earlyNew = $this->createCustomer(['tanggal_mulai' => Carbon::create(2026, 12, 10)]);
        $lateNew = $this->createCustomer(['tanggal_mulai' => Carbon::create(2026, 12, 25)]);

        $summary = app(BillingGenerationService::class)->generateForSchedule(Carbon::create(2026, 12, 26));

        $this->assertSame(1, $summary['generated']);
        $this->assertSame(1, $summary['generated_new_customers']);
        $this->assertSame(1, $summary['skipped_new_customer']);

        $this->assertDatabaseHas('pembayarans', ['pelanggan_id' => $earlyNew->id, 'bulan_tagihan' => 12, 'tahun_tagihan' => 2026]);
        $this->assertDatabaseMissing('pembayarans', ['pelanggan_id' => $lateNew->id, 'bulan_tagihan' => 12, 'tahun_tagihan' => 2026]);
    }

    public function test_per_payment_date_mode_clamps_february_31_and_catches_up_missed_days(): void
    {
        app(BillingSettingService::class)->save([
            'auto_generate_enabled' => true,
            'generation_mode' => BillingSettingService::MODE_PER_PAYMENT_DATE,
            'monthly_generate_day' => 1,
            'bill_new_customer_immediately' => false,
            'new_customer_cutoff_day' => null,
            'include_bayar_double' => true,
        ]);

        $due10 = $this->createCustomer(['tanggal_pembayaran' => 10]);
        $due25 = $this->createCustomer(['tanggal_pembayaran' => 25]);
        $due31 = $this->createCustomer(['tanggal_pembayaran' => 31]);

        $service = app(BillingGenerationService::class);

        // On Feb 12: due10 is caught up (>= 10), due25 & due31 wait
        $midFeb = $service->generateForSchedule(Carbon::create(2027, 2, 12));
        $this->assertSame(1, $midFeb['generated']);
        $this->assertSame(2, $midFeb['skipped_not_due_yet']);
        $this->assertDatabaseHas('pembayarans', ['pelanggan_id' => $due10->id, 'bulan_tagihan' => 2, 'tahun_tagihan' => 2027]);

        // On Feb 28 (last day of Feb 2027): due25 and clamped due31 (28) are both generated
        $endFeb = $service->generateForSchedule(Carbon::create(2027, 2, 28));
        $this->assertSame(2, $endFeb['generated']);
        $this->assertDatabaseHas('pembayarans', ['pelanggan_id' => $due25->id, 'bulan_tagihan' => 2, 'tahun_tagihan' => 2027]);
        $this->assertDatabaseHas('pembayarans', ['pelanggan_id' => $due31->id, 'bulan_tagihan' => 2, 'tahun_tagihan' => 2027]);
    }

    public function test_soft_deleted_bill_does_not_cause_unique_constraint_crash(): void
    {
        $customer = $this->createCustomer();

        $bill = Pembayaran::create([
            'kode_pembayaran' => 'ISP2026120001',
            'pelanggan_id' => $customer->id,
            'paket_id' => $this->paket->id,
            'nama_paket' => $this->paket->nama_paket,
            'harga_paket' => $this->paket->harga,
            'bulan_tagihan' => 12,
            'tahun_tagihan' => 2026,
            'jumlah' => $this->paket->harga,
            'status' => 'belum_bayar',
            'penagih_id' => $this->penagih->id,
        ]);
        $bill->delete();

        $summary = app(BillingGenerationService::class)->generateForPeriod(12, 2026, Carbon::create(2026, 12, 5));

        $this->assertSame(0, $summary['generated']);
        $this->assertSame(1, $summary['skipped_existing']);
    }

    public function test_monthly_commands_succeed_with_kode_pembayaran_and_auto_generate_toggle_works(): void
    {
        $customer = $this->createCustomer(['tanggal_mulai' => Carbon::create(2026, 10, 1)]);

        app(BillingSettingService::class)->save([
            'auto_generate_enabled' => false,
            'generation_mode' => BillingSettingService::MODE_MONTHLY_FIRST,
            'monthly_generate_day' => 1,
            'bill_new_customer_immediately' => false,
            'new_customer_cutoff_day' => null,
            'include_bayar_double' => true,
        ]);

        // Scheduled smart command respects auto_generate_enabled=false
        $this->artisan('bills:generate-smart', ['--date' => '2026-12-01'])->assertExitCode(0);
        $this->assertDatabaseCount('pembayarans', 0);

        // Accurate monthly command succeeds non-interactively and fills kode_pembayaran
        $this->artisan('bills:generate-monthly-accurate', ['month' => 12, 'year' => 2026])->assertExitCode(0);
        $this->assertDatabaseHas('pembayarans', [
            'pelanggan_id' => $customer->id,
            'bulan_tagihan' => 12,
            'tahun_tagihan' => 2026,
            'status' => 'belum_bayar',
        ]);

        // Legacy monthly command also succeeds idempotently without SQL error
        $this->artisan('bills:generate-monthly')->assertExitCode(0);
    }

    public function test_settings_ui_and_controller_update_billing_settings_with_permission_guard(): void
    {
        $perm = Permission::firstOrCreate(['name' => 'manage-company-profile', 'guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->givePermissionTo($perm);

        $admin = User::factory()->create(['role' => 'admin']);
        $admin->assignRole($adminRole);

        $viewer = User::factory()->create(['role' => 'operator']);

        // Unauthorized user blocked
        $this->actingAs($viewer)
            ->put(route('settings.billing.update'), [
                'generation_mode' => 'per_payment_date',
                'monthly_generate_day' => 5,
            ])
            ->assertStatus(403);

        // Admin sees Billing tab in Settings
        $this->actingAs($admin)
            ->get(route('settings.index', ['tab' => 'billing']))
            ->assertOk()
            ->assertSee('Pengaturan Generate Tagihan Bulanan')
            ->assertSee('Tagih Pelanggan Baru di Bulan Pemasangan');

        // Admin updates settings including generate_time and auto_isolir
        $this->actingAs($admin)
            ->put(route('settings.billing.update'), [
                'auto_generate_enabled' => '1',
                'generation_mode' => 'per_payment_date',
                'monthly_generate_day' => 5,
                'generate_time' => '06:30',
                'bill_new_customer_immediately' => '1',
                'new_customer_cutoff_day' => 18,
                'include_bayar_double' => '0',
                'auto_isolir_enabled' => '1',
                'auto_isolir_dry_run' => '0',
                'auto_isolir_time' => '10:15',
                'auto_isolir_grace_days' => 5,
                'auto_isolir_max_per_run' => 35,
            ])
            ->assertRedirect(route('settings.index', ['tab' => 'billing']));

        $saved = BillingSetting::first();
        $this->assertNotNull($saved);
        $this->assertTrue($saved->auto_generate_enabled);
        $this->assertSame('per_payment_date', $saved->generation_mode);
        $this->assertSame(5, $saved->monthly_generate_day);
        $this->assertSame('06:30', $saved->generate_time);
        $this->assertTrue($saved->bill_new_customer_immediately);
        $this->assertSame(18, $saved->new_customer_cutoff_day);
        $this->assertFalse($saved->include_bayar_double);
        $this->assertTrue($saved->auto_isolir_enabled);
        $this->assertFalse($saved->auto_isolir_dry_run);
        $this->assertSame('10:15', $saved->auto_isolir_time);
        $this->assertSame(5, $saved->auto_isolir_grace_days);
        $this->assertSame(35, $saved->auto_isolir_max_per_run);
        $this->assertSame('06:30', app(BillingSettingService::class)->getEffective()['generate_time']);
        $this->assertSame('10:15', app(BillingSettingService::class)->getEffective()['auto_isolir_time']);
    }

    public function test_console_schedule_has_single_non_overlapping_bill_generation_job(): void
    {
        $schedule = app(Schedule::class);
        $billEvents = collect($schedule->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'bills:generate'));

        $this->assertCount(1, $billEvents);
        $event = $billEvents->first();
        $this->assertStringContainsString('bills:generate-smart', (string) $event->command);
        $this->assertTrue($event->withoutOverlapping);
    }
}
