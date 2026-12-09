<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olt_service_packages', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 50)->unique();
            $table->integer('service_id');
            $table->integer('vlan_id');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('olt_ont_autofind', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('olt_id');
            $table->unsignedTinyInteger('frame')->nullable();
            $table->unsignedTinyInteger('slot')->nullable();
            $table->unsignedTinyInteger('port')->nullable();
            $table->string('serial_number', 32);
            $table->string('vendor_id', 16)->nullable();
            $table->string('equipment_id', 32)->nullable();
            $table->string('ont_mac', 20)->nullable();
            $table->string('autofind_time', 40)->nullable();
            $table->enum('status', ['pending', 'processing', 'done', 'error'])->default('pending');
            $table->text('last_error')->nullable();
            $table->timestamp('first_seen_at')->useCurrent();
            $table->timestamp('last_seen_at')->nullable();

            $table->unique(['olt_id', 'serial_number'], 'uq_olt_sn');
            $table->index('status');
        });

        Schema::create('olt_provision_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('olt_id')->nullable();
            $table->string('serial_number', 32)->nullable();
            $table->string('customer_id', 32)->nullable();
            $table->unsignedInteger('package_id')->nullable();
            $table->string('step', 30)->nullable();
            $table->boolean('success')->nullable();
            $table->text('command')->nullable();
            $table->text('output')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['olt_id', 'serial_number']);
            $table->index('customer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_provision_logs');
        Schema::dropIfExists('olt_ont_autofind');
        Schema::dropIfExists('olt_service_packages');
    }
};