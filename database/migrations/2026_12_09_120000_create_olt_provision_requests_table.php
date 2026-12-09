<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olt_provision_requests', function (Blueprint $table) {
            $table->id();
            $table->string('serial_number', 32)->unique();
            $table->unsignedInteger('package_id');
            $table->string('customer_id', 32)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('status', 24)->default('waiting_autofind');
            $table->unsignedBigInteger('autofind_id')->nullable();
            $table->unsignedBigInteger('olt_id')->nullable();
            $table->unsignedInteger('ont_id')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['status', 'serial_number']);
            $table->index('olt_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_provision_requests');
    }
};
