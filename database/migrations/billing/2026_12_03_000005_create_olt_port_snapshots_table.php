<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'billing';

    public function up(): void
    {
        Schema::connection('billing')->create('olt_port_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('olt_id');
            $table->unsignedTinyInteger('frame');
            $table->unsignedTinyInteger('slot');
            $table->unsignedTinyInteger('port');
            $table->unsignedSmallInteger('total_ont')->default(0);
            $table->unsignedSmallInteger('online')->default(0);
            $table->unsignedSmallInteger('offline')->default(0);
            $table->unsignedSmallInteger('los')->default(0);
            $table->unsignedSmallInteger('dying_gasp')->default(0);
            $table->string('state', 16)->default('inactive');
            $table->string('scrape_run_uuid', 36)->nullable();
            $table->dateTime('scanned_at');
            $table->timestamps();
            $table->unique(
                ['olt_id', 'frame', 'slot', 'port'],
                'olt_port_snapshots_position_unique'
            );
            $table->index(['olt_id', 'frame', 'scanned_at'], 'olt_port_snapshots_frame_scanned_index');
        });
    }

    public function down(): void
    {
        Schema::connection('billing')->dropIfExists('olt_port_snapshots');
    }
};
