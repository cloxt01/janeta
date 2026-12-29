<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('atlas_map_features', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('type', 48)->index();
            $table->string('code', 100)->nullable()->index();
            $table->string('description', 1000)->nullable();
            $table->json('geometry');
            $table->json('properties')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('atlas_map_features');
    }
};
