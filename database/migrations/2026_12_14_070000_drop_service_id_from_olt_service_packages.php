<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('olt_service_packages', 'service_id')) {
            Schema::table('olt_service_packages', function (Blueprint $table) {
                $table->dropColumn('service_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('olt_service_packages', 'service_id')) {
            Schema::table('olt_service_packages', function (Blueprint $table) {
                $table->unsignedInteger('service_id')->nullable();
            });

            Schema::table('olt_service_packages', function (Blueprint $table) {
                $table->unsignedInteger('service_id')->nullable()->change();
            });

            \Illuminate\Support\Facades\DB::table('olt_service_packages')
                ->update(['service_id' => \Illuminate\Support\Facades\DB::raw('ont_lineprofile_id')]);
        }
    }
};