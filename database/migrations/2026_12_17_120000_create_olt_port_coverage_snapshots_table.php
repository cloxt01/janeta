<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olt_port_coverage_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('olt_id');
            $table->unsignedInteger('frame');
            $table->unsignedInteger('slot');
            $table->unsignedInteger('port');
            $table->unsignedInteger('total_ont')->default(0);
            $table->unsignedInteger('total_customer')->default(0);
            $table->longText('branches')->nullable();
            $table->longText('cities')->nullable();
            $table->longText('kelurahans')->nullable();
            $table->longText('areas')->nullable();
            $table->longText('sub_areas')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['olt_id', 'frame', 'slot', 'port'],
                'olt_port_coverage_position_unique'
            );
            $table->index(['olt_id', 'slot'], 'olt_port_coverage_olt_slot_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_port_coverage_snapshots');
    }
};
