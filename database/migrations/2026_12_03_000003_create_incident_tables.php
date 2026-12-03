<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incidents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('olt_id');
            $table->unsignedTinyInteger('frame');
            $table->unsignedTinyInteger('slot');
            $table->unsignedTinyInteger('port');
            $table->unsignedSmallInteger('threshold');
            $table->dateTime('started_at');
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
            $table->index(
                ['olt_id', 'frame', 'slot', 'port', 'resolved_at'],
                'incidents_port_status_index'
            );
        });

        Schema::create('incident_customers', function (Blueprint $table): void {
            $table->unsignedBigInteger('incident_id');
            $table->unsignedBigInteger('olt_id');
            $table->unsignedInteger('frame');
            $table->unsignedInteger('slot');
            $table->unsignedInteger('port');
            $table->unsignedInteger('ont_id');
            $table->string('customer_id', 30)->nullable();
            $table->dateTime('down_at');
            $table->dateTime('up_at')->nullable();
            $table->dateTime('up_email_sent_at')->nullable();
            $table->primary(
                ['incident_id', 'olt_id', 'frame', 'slot', 'port', 'ont_id'],
                'incident_customers_primary'
            );
            $table->foreign('incident_id')
                ->references('id')
                ->on('incidents')
                ->cascadeOnDelete();
            $table->index(['incident_id', 'up_at'], 'incident_customers_recovery_index');
            $table->index(['customer_id', 'down_at'], 'incident_customers_customer_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_customers');
        Schema::dropIfExists('incidents');
    }
};
