<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'billing';

    public function up(): void
    {
        Schema::table('ont_snapshots', function (Blueprint $table): void {
            $table->string('wan_ip_address', 45)->nullable()->after('ip_address');
        });
    }

    public function down(): void
    {
        Schema::table('ont_snapshots', function (Blueprint $table): void {
            $table->dropColumn('wan_ip_address');
        });
    }
};
