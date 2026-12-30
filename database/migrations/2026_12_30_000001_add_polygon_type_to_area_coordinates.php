<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('area_coordinates', function (Blueprint $table): void {
            $table->string('polygon_type', 30)->default('cluster')->after('cluster_name');
        });
    }

    public function down(): void
    {
        Schema::table('area_coordinates', function (Blueprint $table): void {
            $table->dropColumn('polygon_type');
        });
    }
};
