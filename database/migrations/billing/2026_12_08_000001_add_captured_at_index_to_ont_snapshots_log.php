<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'billing';

    public function up(): void
    {
        $schema = Schema::connection('billing');

        if (! $schema->hasIndex('ont_snapshots_log', 'ont_snapshots_log_captured_at_index')) {
            $schema->table('ont_snapshots_log', function (Blueprint $table): void {
                $table->index('captured_at', 'ont_snapshots_log_captured_at_index');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('billing');

        if ($schema->hasIndex('ont_snapshots_log', 'ont_snapshots_log_captured_at_index')) {
            $schema->table('ont_snapshots_log', function (Blueprint $table): void {
                $table->dropIndex('ont_snapshots_log_captured_at_index');
            });
        }
    }
};
