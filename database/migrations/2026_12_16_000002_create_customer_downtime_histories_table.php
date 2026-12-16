<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('mysql')->create('customer_downtime_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('olt_id')->index();
            $table->string('customer_id', 100)->nullable()->index();
            $table->string('serial_number', 32)->index();
            $table->unsignedSmallInteger('frame');
            $table->unsignedSmallInteger('slot');
            $table->unsignedSmallInteger('port');
            $table->unsignedSmallInteger('ont_id');
            $table->dateTime('down_at')->index();
            $table->dateTime('up_at')->nullable()->index();
            $table->unsignedBigInteger('duration_seconds')->nullable();
            $table->string('down_cause', 150)->nullable();
            $table->string('status', 20)->default('ONGOING')->index();
            $table->timestamps();
            $table->index(['olt_id', 'frame', 'slot', 'port']);
            $table->index(['customer_id', 'down_at']);
            $table->index(['serial_number', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('customer_downtime_histories');
    }
};
