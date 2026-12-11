<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('billing_settings') || Schema::hasColumn('billing_settings', 'auto_isolir_enabled')) {
            return;
        }

        Schema::table('billing_settings', function (Blueprint $table) {
            $table->boolean('auto_isolir_enabled')->default(false)->after('include_bayar_double');
            $table->boolean('auto_isolir_dry_run')->default(true)->after('auto_isolir_enabled');
            $table->string('auto_isolir_time', 5)->default('09:30')->after('auto_isolir_dry_run');
            $table->unsignedTinyInteger('auto_isolir_grace_days')->default(3)->after('auto_isolir_time');
            $table->unsignedSmallInteger('auto_isolir_max_per_run')->default(20)->after('auto_isolir_grace_days');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('billing_settings') || !Schema::hasColumn('billing_settings', 'auto_isolir_enabled')) {
            return;
        }

        Schema::table('billing_settings', function (Blueprint $table) {
            $table->dropColumn([
                'auto_isolir_enabled',
                'auto_isolir_dry_run',
                'auto_isolir_time',
                'auto_isolir_grace_days',
                'auto_isolir_max_per_run',
            ]);
        });
    }
};
