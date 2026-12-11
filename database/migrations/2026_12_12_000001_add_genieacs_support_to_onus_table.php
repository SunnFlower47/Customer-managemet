<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onus', function (Blueprint $table) {
            $table->dropForeign(['olt_id']);
        });

        Schema::table('onus', function (Blueprint $table) {
            $table->unsignedBigInteger('olt_id')->nullable()->change();
        });

        Schema::table('onus', function (Blueprint $table) {
            $table->foreign('olt_id')->references('id')->on('olts')->nullOnDelete();

            $table->string('genieacs_device_id')->nullable()->unique()->after('serial_number');
            $table->string('source', 20)->default('olt')->after('genieacs_device_id');
            $table->timestamp('acs_last_inform_at')->nullable()->after('last_synced_at');
            $table->string('acs_product_class')->nullable()->after('model');
            $table->string('acs_software_version')->nullable()->after('acs_product_class');
            $table->string('acs_wan_ip', 45)->nullable()->after('ip_address');
            $table->string('acs_pppoe_username')->nullable()->after('acs_wan_ip');
            $table->decimal('acs_rx_power', 8, 2)->nullable()->after('rx_power');
            $table->string('acs_ssid_24')->nullable()->after('acs_pppoe_username');
            $table->string('acs_ssid_5')->nullable()->after('acs_ssid_24');
            $table->unsignedInteger('acs_connected_hosts_count')->default(0)->after('acs_ssid_5');
            $table->json('acs_snapshot')->nullable()->after('olt_config');

            $table->index('source');
            $table->index('acs_pppoe_username');
            $table->index('acs_last_inform_at');
        });
    }

    public function down(): void
    {
        Schema::table('onus', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropIndex(['acs_pppoe_username']);
            $table->dropIndex(['acs_last_inform_at']);
            $table->dropUnique(['genieacs_device_id']);

            $table->dropColumn([
                'genieacs_device_id',
                'source',
                'acs_last_inform_at',
                'acs_product_class',
                'acs_software_version',
                'acs_wan_ip',
                'acs_pppoe_username',
                'acs_rx_power',
                'acs_ssid_24',
                'acs_ssid_5',
                'acs_connected_hosts_count',
                'acs_snapshot',
            ]);
        });
    }
};
