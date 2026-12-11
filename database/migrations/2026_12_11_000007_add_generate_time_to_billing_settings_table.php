<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('billing_settings') || Schema::hasColumn('billing_settings', 'generate_time')) {
            return;
        }

        Schema::table('billing_settings', function (Blueprint $table) {
            $table->string('generate_time', 5)->default('08:00')->after('monthly_generate_day');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('billing_settings') || !Schema::hasColumn('billing_settings', 'generate_time')) {
            return;
        }

        Schema::table('billing_settings', function (Blueprint $table) {
            $table->dropColumn('generate_time');
        });
    }
};
