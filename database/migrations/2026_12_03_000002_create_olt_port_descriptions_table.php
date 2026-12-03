<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olt_port_descriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('olt_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('frame');
            $table->unsignedTinyInteger('slot');
            $table->unsignedTinyInteger('port');
            $table->string('description')->nullable();
            $table->timestamps();
            $table->unique(['olt_id', 'frame', 'slot', 'port'], 'olt_port_desc_position_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_port_descriptions');
    }
};
