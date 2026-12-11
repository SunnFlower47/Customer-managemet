<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumns('pelanggans', ['latitude', 'longitude', 'odp_id'])) {
            return;
        }

        Schema::table('pelanggans', function (Blueprint $table) {
            if (!Schema::hasColumn('pelanggans', 'latitude')) {
                $table->decimal('latitude', 10, 8)->nullable()->after('alamat');
            }
            if (!Schema::hasColumn('pelanggans', 'longitude')) {
                $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
            }
            if (!Schema::hasColumn('pelanggans', 'odp_id')) {
                $table->unsignedBigInteger('odp_id')->nullable()->after('longitude');
                $table->foreign('odp_id')->references('id')->on('odps')->onDelete('set null');
                $table->index('odp_id');
            }
            if (Schema::hasColumns('pelanggans', ['latitude', 'longitude'])) {
                $table->index(['latitude', 'longitude']);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pelanggans', function (Blueprint $table) {
            $table->dropForeign(['odp_id']);
            $table->dropIndex(['latitude', 'longitude']);
            $table->dropIndex(['odp_id']);
            $table->dropColumn(['latitude', 'longitude', 'odp_id']);
        });
    }
};


