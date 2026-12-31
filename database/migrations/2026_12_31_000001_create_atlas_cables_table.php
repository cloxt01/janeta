<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('atlas_cables', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('type', 40);
            $table->string('source_type', 30);
            $table->unsignedBigInteger('source_id');
            $table->string('destination_type', 30);
            $table->unsignedBigInteger('destination_id');
            $table->unsignedInteger('cores')->nullable();
            $table->string('status', 30)->default('active');
            $table->json('geometry');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['source_type', 'source_id']);
            $table->index(['destination_type', 'destination_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('atlas_cables');
    }
};
