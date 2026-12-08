<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;



return new class extends Migration {
    protected $connection = 'billing';
    public function up(): void
    {
        Schema::create('ont_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('olt_id');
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
            $table->dateTime('last_optical_at')->nullable();
            $table->dateTime('last_scraped_at')->nullable();
            $table->dateTime('detail_scraped_at')->nullable();
            $table->timestamps();
            $table->unique(['olt_id', 'frame', 'slot', 'port', 'ont_id'], 'ont_position_unique');
            $table->index(['serial_number'], 'ont_snapshots_serial_number_index');
            $table->index(['ont_model'], 'ont_snapshots_ont_model_index');
            $table->index(['customer_id'], 'ont_snapshots_customer_id_index');
            $table->index(['run_state'], 'ont_snapshots_run_state_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ont_snapshots');
    }
};
