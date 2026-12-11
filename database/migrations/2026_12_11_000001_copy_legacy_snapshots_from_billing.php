<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    /**
     * Copy legacy operational snapshots from Billing to the main JANETA database.
     *
     * Source rows are intentionally retained. insertOrIgnore makes the copy safe
     * to retry if a deployment is interrupted; IDs and all shared columns persist.
     */
    public function up(): void
    {
        if (! config('database.connections.billing.host') || ! config('database.connections.billing.database')) {
            return;
        }

        $tables = ['ont_snapshots', 'ont_snapshots_log', 'olt_port_snapshots'];

        foreach ($tables as $table) {
            if (! Schema::connection('billing')->hasTable($table)
                || ! Schema::connection('mysql')->hasTable($table)) {
                continue;
            }

            $sourceColumns = Schema::connection('billing')->getColumnListing($table);
            $targetColumns = array_flip(Schema::connection('mysql')->getColumnListing($table));
            $columns = array_values(array_filter(
                $sourceColumns,
                static fn (string $column): bool => isset($targetColumns[$column])
            ));

            if (! in_array('id', $columns, true)) {
                throw new RuntimeException("Cannot migrate {$table}: primary key id is missing.");
            }

            DB::connection('billing')->table($table)
                ->select($columns)
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($table, $columns): void {
                    $payload = $rows->map(
                        static fn ($row): array => array_intersect_key(
                            (array) $row,
                            array_flip($columns)
                        )
                    )->all();

                    if ($payload !== []) {
                        DB::connection('mysql')->table($table)->insertOrIgnore($payload);
                    }
                });
        }
    }

    public function down(): void
    {
        // No destructive rollback: copied data is retained in JANETA and the
        // original Billing tables are deliberately left untouched.
    }
};
