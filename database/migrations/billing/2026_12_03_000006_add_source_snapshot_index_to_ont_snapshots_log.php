<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'billing';

    public function up(): void
    {
        Schema::connection('billing')->table('ont_snapshots_log', function (Blueprint $table): void {
            $table->index(
                ['source_snapshot_id', 'captured_at'],
                'ont_snapshots_log_source_captured_index'
            );
        });
    }

    public function down(): void
    {
        Schema::connection('billing')->table('ont_snapshots_log', function (Blueprint $table): void {
            $table->dropIndex('ont_snapshots_log_source_captured_index');
        });
    }
};
