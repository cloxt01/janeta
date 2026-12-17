<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olt_remote_packages', function (Blueprint $table) {
            $table->boolean('ip_config_enabled')->default(true)->after('is_active');
            $table->boolean('service_port_enabled')->default(true)->after('ip_config_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('olt_remote_packages', function (Blueprint $table) {
            $table->dropColumn(['ip_config_enabled', 'service_port_enabled']);
        });
    }
};
