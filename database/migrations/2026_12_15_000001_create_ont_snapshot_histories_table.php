<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection('mysql')->create('ont_snapshot_histories', function (Blueprint $table): void {
            $table->id();
            $table->string('serial_number');
            $table->unsignedBigInteger('olt_id');
            $table->unsignedTinyInteger('frame');
            $table->unsignedTinyInteger('slot');
            $table->unsignedTinyInteger('port');
            $table->unsignedSmallInteger('ont_id');
            $table->string('description')->nullable();
            $table->string('control_flag')->nullable();
            $table->string('run_state')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('removed_at');
            $table->string('last_run_id', 36)->nullable();
            $table->string('reason', 50)->default('not_found');
            $table->json('snapshot_data')->nullable();
            $table->timestamps();

            $table->index(['serial_number', 'removed_at'], 'ont_history_serial_removed_index');
            $table->index(['olt_id', 'removed_at'], 'ont_history_olt_removed_index');
            $table->index(['last_run_id'], 'ont_history_run_index');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('ont_snapshot_histories');
    }
};
