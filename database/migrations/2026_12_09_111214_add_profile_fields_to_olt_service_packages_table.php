<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olt_service_packages', function (Blueprint $table) {
            $table->unsignedInteger('ont_lineprofile_id')->nullable()->after('service_id');
            $table->unsignedInteger('ont_srvprofile_id')->nullable()->after('ont_lineprofile_id');
            $table->unsignedInteger('gemport')->nullable()->after('ont_srvprofile_id');
        });

        // Migrasikan nilai service_id lama ke kedua profile.
        DB::table('olt_service_packages')
            ->whereNotNull('service_id')
            ->update([
                'ont_lineprofile_id' => DB::raw('service_id'),
                'ont_srvprofile_id' => DB::raw('service_id'),
            ]);
    }

    public function down(): void
    {
        Schema::table('olt_service_packages', function (Blueprint $table) {
            $table->dropColumn([
                'ont_lineprofile_id',
                'ont_srvprofile_id',
                'gemport',
            ]);
        });
    }
};