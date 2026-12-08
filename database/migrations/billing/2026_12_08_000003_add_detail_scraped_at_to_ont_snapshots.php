<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'billing';

    public function up(): void
    {
        $schema = Schema::connection('billing');

        if (! $schema->hasColumn('ont_snapshots', 'detail_scraped_at')) {
            $schema->table('ont_snapshots', function (Blueprint $table): void {
                $table->dateTime('detail_scraped_at')->nullable();
            });
        }

        if ($schema->hasColumn('ont_snapshots', 'raw')) {
            DB::connection('billing')->table('ont_snapshots')
                ->whereNotNull('raw')
                ->whereNull('detail_scraped_at')
                ->update([
                    'detail_scraped_at' => DB::raw('COALESCE(last_scraped_at, updated_at, created_at, CURRENT_TIMESTAMP)'),
                ]);
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('billing');

        if ($schema->hasColumn('ont_snapshots', 'detail_scraped_at')) {
            $schema->table('ont_snapshots', function (Blueprint $table): void {
                $table->dropColumn('detail_scraped_at');
            });
        }
    }
};
