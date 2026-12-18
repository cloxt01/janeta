<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olt_port_descriptions', function (Blueprint $table): void {
            $table->integer('rk_id')->nullable()->after('port');
        });
    }

    public function down(): void
    {
        Schema::table('olt_port_descriptions', function (Blueprint $table): void {
            $table->dropColumn('rk_id');
        });
    }
};
