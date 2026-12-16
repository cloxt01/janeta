<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olt_remote_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('olt_id')->unique()->constrained('olts')->cascadeOnDelete();
            $table->unsignedInteger('vlan_id')->default(126);
            $table->unsignedInteger('gemport');
            $table->string('ip_mode', 16)->default('dhcp');
            $table->unsignedTinyInteger('priority')->default(5);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'olt_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_remote_packages');
    }
};
