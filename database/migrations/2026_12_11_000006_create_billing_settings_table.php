<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('billing_settings')) {
            return;
        }

        Schema::create('billing_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('auto_generate_enabled')->default(true);
            $table->string('generation_mode', 30)->default('monthly_first');
            $table->unsignedTinyInteger('monthly_generate_day')->default(1);
            $table->boolean('bill_new_customer_immediately')->default(false);
            $table->unsignedTinyInteger('new_customer_cutoff_day')->nullable();
            $table->boolean('include_bayar_double')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_settings');
    }
};
