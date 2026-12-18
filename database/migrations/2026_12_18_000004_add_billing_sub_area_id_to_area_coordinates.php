<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('area_coordinates', 'billing_sub_area_id')) {
            Schema::table('area_coordinates', function (Blueprint $table): void {
                $table->unsignedBigInteger('billing_sub_area_id')->nullable()->after('cluster_name');
                $table->index('billing_sub_area_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('area_coordinates', 'billing_sub_area_id')) {
            Schema::table('area_coordinates', function (Blueprint $table): void {
                $table->dropIndex(['billing_sub_area_id']);
                $table->dropColumn('billing_sub_area_id');
            });
        }
    }
};
