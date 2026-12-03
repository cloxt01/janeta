<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scrape_runs', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('olt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('api_client_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 20);            // single_sn | single_fsp | bulk | test
            $t->string('target')->nullable();  // SN / F-S-P-ONT / daftar port
            $t->string('status', 10)->default('running'); // running|success|partial|failed
            $t->unsignedInteger('total_onts')->default(0);
            $t->boolean('saved')->default(false);
            $t->text('error')->nullable();
            $t->json('meta')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->timestamps();
            $t->index(['olt_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scrape_runs');
    }
};
