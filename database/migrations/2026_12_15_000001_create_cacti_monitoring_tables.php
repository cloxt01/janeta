<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cacti_devices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('cacti_host_id')->unique();
            $table->string('hostname')->nullable();
            $table->string('description')->nullable();
            $table->string('management_ip', 45)->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->string('availability')->default('unknown');
            $table->timestamp('last_polled_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['is_enabled', 'availability']);
        });

        Schema::create('cacti_interfaces', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cacti_device_id')->constrained('cacti_devices')->cascadeOnDelete();
            $table->unsignedBigInteger('cacti_data_local_id')->unique();
            $table->unsignedBigInteger('cacti_snmp_query_id')->nullable();
            $table->string('if_name')->nullable();
            $table->string('if_alias')->nullable();
            $table->string('if_descr')->nullable();
            $table->string('if_ip')->nullable();
            $table->string('rrd_path')->nullable();
            $table->string('in_ds_name')->nullable();
            $table->string('out_ds_name')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['cacti_device_id', 'is_enabled']);
        });

        Schema::create('cacti_metrics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cacti_interface_id')->constrained('cacti_interfaces')->cascadeOnDelete();
            $table->timestamp('sampled_at');
            $table->decimal('traffic_in_bps', 20, 3)->nullable();
            $table->decimal('traffic_out_bps', 20, 3)->nullable();
            $table->string('source')->default('rrd');
            $table->timestamps();
            $table->unique(['cacti_interface_id', 'sampled_at']);
            $table->index(['sampled_at', 'cacti_interface_id']);
        });

        Schema::create('cacti_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('run_uuid')->unique();
            $table->string('status', 20)->default('running');
            $table->unsignedInteger('devices_seen')->default(0);
            $table->unsignedInteger('interfaces_seen')->default(0);
            $table->unsignedInteger('metrics_saved')->default(0);
            $table->text('message')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cacti_sync_logs');
        Schema::dropIfExists('cacti_metrics');
        Schema::dropIfExists('cacti_interfaces');
        Schema::dropIfExists('cacti_devices');
    }
};
