<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_enabled')->default(true);
            $table->string('mode', 16)->default('webhook'); // webhook | polling
            $table->unsignedInteger('alert_cooldown_seconds')->default(300);
            $table->unsignedInteger('alert_anti_flap_polls')->default(2);
            $table->unsignedInteger('alert_anti_flap_minutes')->default(0);
            $table->unsignedInteger('mikrotik_down_consecutive_failures')->default(3);
            $table->unsignedInteger('mass_outage_threshold')->default(3);
            $table->unsignedInteger('mass_outage_window_seconds')->default(120);
            $table->unsignedInteger('action_rate_limit_per_hour')->default(20);
            $table->unsignedInteger('confirmation_ttl_seconds')->default(60);
            $table->unsignedInteger('link_token_ttl_minutes')->default(10);

            // Toggle per kategori notifikasi
            $table->boolean('notify_onu_alerts')->default(true);
            $table->boolean('notify_olt_alerts')->default(true);
            $table->boolean('notify_mikrotik_health')->default(true);
            $table->boolean('notify_payment_proof')->default(true);
            $table->boolean('notify_overdue_summary')->default(true);
            $table->boolean('notify_isolir_events')->default(true);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_settings');
    }
};
