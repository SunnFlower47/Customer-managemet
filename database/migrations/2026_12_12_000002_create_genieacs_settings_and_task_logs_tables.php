<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('genieacs_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_enabled')->default(false);
            $table->boolean('auto_sync_enabled')->default(false);
            $table->unsignedInteger('sync_interval_minutes')->default(15);
            $table->boolean('auto_link_by_pppoe')->default(true);
            $table->boolean('use_connection_request')->default(true);
            $table->unsignedInteger('online_threshold_minutes')->default(15);
            $table->boolean('allow_pppoe_write')->default(false);
            $table->unsignedInteger('default_wlan_24_index')->default(1);
            $table->unsignedInteger('default_wlan_5_index')->default(5);
            $table->timestamps();
        });

        Schema::create('genieacs_task_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('onu_id')->nullable()->constrained('onus')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('genieacs_device_id')->index();
            $table->string('task_type', 50)->index(); // summon | update_wifi | reboot | update_pppoe
            $table->string('genieacs_task_id')->nullable();
            $table->string('status', 30)->default('queued')->index(); // executed | queued | failed
            $table->string('summary');
            $table->json('payload_redacted')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            $table->index(['onu_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('genieacs_task_logs');
        Schema::dropIfExists('genieacs_settings');
    }
};
