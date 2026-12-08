<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pemetaan area/sub-area billing (tbl_area, tbl_area_sub) ke folder KMZ.
        Schema::create('area_kmz_maps', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('area_id');
            $table->unsignedInteger('sub_area_id')->nullable();
            $table->string('area_name');
            $table->string('sub_area_name')->nullable();
            $table->string('branch', 20)->nullable();         // DTI | BATAVIA
            $table->string('kmz_hint')->nullable();           // kata kunci folder/cluster di KMZ
            $table->string('confidence', 10)->default('none'); // high | review | none
            $table->boolean('confirmed')->default(false);     // sudah dicek manusia
            $table->timestamps();

            $table->unique(['area_id', 'sub_area_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('area_kmz_maps');
    }
};
