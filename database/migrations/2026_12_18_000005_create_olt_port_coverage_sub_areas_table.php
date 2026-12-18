<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('olt_port_coverage_sub_areas')) {
            return;
        }

        Schema::create('olt_port_coverage_sub_areas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('olt_port_coverage_snapshot_id');
            $table->foreign('olt_port_coverage_snapshot_id', 'opcsa_snapshot_fk')
                ->references('id')
                ->on('olt_port_coverage_snapshots')
                ->cascadeOnDelete();
            // This ID belongs to the existing Billing connection (tbl_area_sub.id).
            // It intentionally has no cross-database foreign key.
            $table->unsignedBigInteger('billing_sub_area_id');
            $table->timestamps();

            $table->unique(
                ['olt_port_coverage_snapshot_id', 'billing_sub_area_id'],
                'olt_coverage_sub_area_unique'
            );
            $table->index('billing_sub_area_id', 'olt_coverage_billing_sub_area_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_port_coverage_sub_areas');
    }
};
