<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('area_coordinates', 'cluster_name') && ! Schema::hasColumn('area_coordinates', 'name')) {
            Schema::table('area_coordinates', function (Blueprint $table) {
                $table->renameColumn('cluster_name', 'name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('area_coordinates', 'name') && ! Schema::hasColumn('area_coordinates', 'cluster_name')) {
            Schema::table('area_coordinates', function (Blueprint $table) {
                $table->renameColumn('name', 'cluster_name');
            });
        }
    }
};
