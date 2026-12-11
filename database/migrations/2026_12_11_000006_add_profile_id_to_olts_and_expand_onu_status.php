<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('olts') && !Schema::hasColumn('olts', 'profile_id')) {
            Schema::table('olts', function (Blueprint $table) {
                $table->string('profile_id', 100)->nullable()->after('model');
                $table->index('profile_id');
            });
        }

        if (Schema::hasTable('onus') && Schema::hasColumn('onus', 'status')) {
            $driver = Schema::getConnection()->getDriverName();
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement(
                    "ALTER TABLE `onus` MODIFY COLUMN `status` ENUM('online','offline','dying_gasp','los','auth_failed','syncing','unknown') NOT NULL DEFAULT 'unknown'"
                );
            } else {
                // SQLite / PostgreSQL: relax enum check to string(32) so auth_failed & syncing are accepted
                Schema::table('onus', function (Blueprint $table) {
                    $table->string('status', 32)->default('unknown')->change();
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('olts') && Schema::hasColumn('olts', 'profile_id')) {
            Schema::table('olts', function (Blueprint $table) {
                $table->dropIndex(['profile_id']);
                $table->dropColumn('profile_id');
            });
        }
    }
};
