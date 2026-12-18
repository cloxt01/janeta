<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('area_coordinates', function (Blueprint $table): void {
            $table->unsignedBigInteger('billing_area_id')->nullable()->after('cluster_name');
            $table->index('billing_area_id');
        });
    }

    public function down(): void
    {
        Schema::table('area_coordinates', function (Blueprint $table): void {
            $table->dropIndex(['billing_area_id']);
            $table->dropColumn('billing_area_id');
        });
    }
};
