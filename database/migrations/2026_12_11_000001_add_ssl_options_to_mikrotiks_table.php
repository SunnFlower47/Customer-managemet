<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mikrotiks', function (Blueprint $table) {
            $table->boolean('use_ssl')->default(false)->after('port');
            $table->boolean('ssl_verify')->default(true)->after('use_ssl');
        });
    }

    public function down(): void
    {
        Schema::table('mikrotiks', function (Blueprint $table) {
            $table->dropColumn(['use_ssl', 'ssl_verify']);
        });
    }
};
