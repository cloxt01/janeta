<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table): void {
            $table->string('title', 180)->nullable()->after('id');
            $table->text('comment')->nullable()->after('title');
            $table->string('event_type', 24)->default('LOS')->after('comment');
        });

        Schema::create('incident_ports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('incident_id');
            $table->unsignedBigInteger('olt_id');
            $table->unsignedInteger('frame');
            $table->unsignedInteger('slot');
            $table->unsignedInteger('port');
            $table->unsignedSmallInteger('threshold');
            $table->dateTime('started_at');
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
            $table->foreign('incident_id')->references('id')->on('incidents')->cascadeOnDelete();
            $table->unique(['incident_id', 'olt_id', 'frame', 'slot', 'port'], 'incident_ports_position_unique');
            $table->index(['olt_id', 'frame', 'slot', 'port', 'resolved_at'], 'incident_ports_position_status_index');
        });

        // Backfill: setiap incident lama menjadi parent dengan satu child port.
        DB::table('incidents')->orderBy('id')->chunkById(500, function ($incidents): void {
            foreach ($incidents as $incident) {
                DB::table('incident_ports')->insertOrIgnore([
                    'incident_id' => $incident->id,
                    'olt_id' => $incident->olt_id,
                    'frame' => $incident->frame,
                    'slot' => $incident->slot,
                    'port' => $incident->port,
                    'threshold' => $incident->threshold,
                    'started_at' => $incident->started_at,
                    'resolved_at' => $incident->resolved_at,
                    'created_at' => $incident->created_at ?? now(),
                    'updated_at' => $incident->updated_at ?? now(),
                ]);
                DB::table('incidents')->where('id', $incident->id)->update([
                    'title' => 'Gangguan mass LOS',
                    'event_type' => 'LOS',
                ]);
            }
        });

        Schema::table('incidents', function (Blueprint $table): void {
            $table->dropIndex('incidents_port_status_index');
            $table->dropColumn(['olt_id', 'frame', 'slot', 'port', 'threshold']);
        });
    }

    public function down(): void
    {
        Schema::table('incidents', function (Blueprint $table): void {
            $table->unsignedBigInteger('olt_id')->nullable();
            $table->unsignedTinyInteger('frame')->nullable();
            $table->unsignedTinyInteger('slot')->nullable();
            $table->unsignedTinyInteger('port')->nullable();
            $table->unsignedSmallInteger('threshold')->default(1);
        });

        DB::table('incidents')->orderBy('id')->chunkById(500, function ($incidents): void {
            foreach ($incidents as $incident) {
                $port = DB::table('incident_ports')->where('incident_id', $incident->id)->orderBy('id')->first();
                if ($port) {
                    DB::table('incidents')->where('id', $incident->id)->update([
                        'olt_id' => $port->olt_id,
                        'frame' => $port->frame,
                        'slot' => $port->slot,
                        'port' => $port->port,
                        'threshold' => $port->threshold,
                    ]);
                }
            }
        });

        Schema::table('incidents', function (Blueprint $table): void {
            $table->dropColumn(['title', 'comment', 'event_type']);
            $table->index(['olt_id', 'frame', 'slot', 'port', 'resolved_at'], 'incidents_port_status_index');
        });
        Schema::dropIfExists('incident_ports');
    }
};
