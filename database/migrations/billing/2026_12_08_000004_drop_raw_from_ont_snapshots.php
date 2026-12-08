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

        if ($schema->hasColumn('ont_snapshots', 'raw')) {
            $schema->table('ont_snapshots', function (Blueprint $table): void {
                $table->dropColumn('raw');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('billing');

        if (! $schema->hasColumn('ont_snapshots', 'raw')) {
            $schema->table('ont_snapshots', function (Blueprint $table): void {
                $table->json('raw')->nullable();
            });
        }
    }
};
