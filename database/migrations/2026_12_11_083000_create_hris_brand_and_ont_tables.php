<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection('mysql')->create('hris_brand', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('code', 32)->unique();
            $table->timestamps();
            $table->unique('name');
        });

        Schema::connection('mysql')->create('hris_ont', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->nullable()->constrained('hris_brand')->nullOnDelete();
            $table->string('type', 100)->unique();
            $table->boolean('dual_band')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('hris_ont');
        Schema::connection('mysql')->dropIfExists('hris_brand');
    }
};
