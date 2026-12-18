<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('area_coordinates', function (Blueprint $table): void {
            $table->id();
            $table->string('cluster_name', 120)->unique();
            $table->decimal('north_lat', 10, 7);
            $table->decimal('south_lat', 10, 7);
            $table->decimal('east_lon', 11, 7);
            $table->decimal('west_lon', 11, 7);
            $table->json('polygon_coordinates')->nullable();
            $table->string('source', 100)->nullable();
            $table->timestamps();

            $table->index(['north_lat', 'south_lat']);
            $table->index(['east_lon', 'west_lon']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('area_coordinates');
    }
};
