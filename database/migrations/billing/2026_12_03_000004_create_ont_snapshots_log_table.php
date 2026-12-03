<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'billing';

    public function up(): void
    {
        Schema::connection('billing')->create('ont_snapshots_log', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('source_snapshot_id');
            $table->string('scrape_run_id', 36);
            $table->dateTime('captured_at');
            $table->unsignedBigInteger('olt_id');
            $table->unsignedTinyInteger('frame');
            $table->unsignedTinyInteger('slot');
            $table->unsignedTinyInteger('port');
            $table->unsignedSmallInteger('ont_id');
            $table->string('serial_number');
            $table->string('serial_text')->nullable();
            $table->string('ont_vendor')->nullable();
            $table->string('ont_model')->nullable();
            $table->string('ont_sw_version')->nullable();
            $table->boolean('ont_dual_band')->nullable();
            $table->string('description')->nullable();
            $table->string('customer_id')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('control_flag')->nullable();
            $table->string('run_state')->nullable();
            $table->string('config_state')->nullable();
            $table->string('match_state')->nullable();
            $table->string('line_profile')->nullable();
            $table->string('service_profile')->nullable();
            $table->integer('distance_m')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('wan_ip_address')->nullable();
            $table->unsignedTinyInteger('cpu_percent')->nullable();
            $table->unsignedTinyInteger('memory_percent')->nullable();
            $table->decimal('temperature_c')->nullable();
            $table->decimal('ont_rx_power_dbm')->nullable();
            $table->decimal('ont_tx_power_dbm')->nullable();
            $table->decimal('olt_rx_power_dbm')->nullable();
            $table->decimal('bias_ma')->nullable();
            $table->decimal('voltage_v')->nullable();
            $table->string('last_up_time')->nullable();
            $table->string('last_down_time')->nullable();
            $table->string('last_down_cause')->nullable();
            $table->string('online_duration')->nullable();
            $table->json('raw')->nullable();
            $table->dateTime('last_optical_at')->nullable();
            $table->dateTime('last_scraped_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(
                ['scrape_run_id', 'source_snapshot_id'],
                'ont_snapshots_log_run_snapshot_unique'
            );
            $table->index(['olt_id', 'captured_at'], 'ont_snapshots_log_olt_captured_index');
            $table->index(['customer_id', 'captured_at'], 'ont_snapshots_log_customer_captured_index');
        });
    }

    public function down(): void
    {
        Schema::connection('billing')->dropIfExists('ont_snapshots_log');
    }
};
