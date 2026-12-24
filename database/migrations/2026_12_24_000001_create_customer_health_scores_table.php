<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('mysql')->create('customer_health_scores', function (Blueprint $table) {
            $table->id();
            $table->string('customer_id', 100);
            $table->date('score_date');
            $table->unsignedTinyInteger('score');
            $table->json('factors');
            $table->timestamp('calculated_at');
            $table->unique(['customer_id', 'score_date']);
            $table->index(['score_date', 'score']);
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('customer_health_scores');
    }
};
