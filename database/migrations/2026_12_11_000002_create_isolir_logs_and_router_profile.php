<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mikrotiks', function (Blueprint $table) {
            $table->string('isolir_profile', 100)->nullable()->after('ssl_verify');
        });

        Schema::create('isolir_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pelanggan_id')->constrained('pelanggans')->onDelete('cascade');
            $table->foreignId('mikrotik_id')->nullable()->constrained('mikrotiks')->onDelete('set null');
            $table->string('pppoe_username')->nullable();
            $table->string('action', 30); // isolate, unisolate
            $table->string('mode', 30); // profile, disable
            $table->string('previous_profile', 100)->nullable();
            $table->boolean('previous_disabled')->nullable();
            $table->string('applied_profile', 100)->nullable();
            $table->string('reason');
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('status', 30); // success, skipped, failed
            $table->text('error_message')->nullable();
            $table->timestamp('isolated_at')->nullable();
            $table->timestamp('unisolated_at')->nullable();
            $table->timestamps();

            $table->index(['pelanggan_id', 'action', 'status']);
            $table->index(['pelanggan_id', 'unisolated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('isolir_logs');

        Schema::table('mikrotiks', function (Blueprint $table) {
            $table->dropColumn('isolir_profile');
        });
    }
};
