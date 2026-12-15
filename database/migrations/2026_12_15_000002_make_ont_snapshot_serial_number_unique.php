<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        if (! Schema::connection('mysql')->hasTable('ont_snapshots')) {
            return;
        }

        // Normalize serials before deduplication so case/whitespace variants collapse too.
        DB::connection('mysql')->statement("UPDATE ont_snapshots SET serial_number = UPPER(TRIM(serial_number)) WHERE serial_number IS NOT NULL");

        // Snapshot identity is the ONT serial number, not its current F/S/P/ONT position.
        // Keep the newest duplicate before enforcing global uniqueness.
        DB::connection('mysql')->statement("
            DELETE older FROM ont_snapshots AS older
            INNER JOIN ont_snapshots AS newer
                ON newer.serial_number = older.serial_number
                AND (
                    COALESCE(newer.last_scraped_at, newer.updated_at, newer.created_at, '1000-01-01 00:00:00') > COALESCE(older.last_scraped_at, older.updated_at, older.created_at, '1000-01-01 00:00:00')
                    OR (
                        COALESCE(newer.last_scraped_at, newer.updated_at, newer.created_at, '1000-01-01 00:00:00') = COALESCE(older.last_scraped_at, older.updated_at, older.created_at, '1000-01-01 00:00:00')
                        AND newer.id > older.id
                    )
                )
            WHERE older.serial_number IS NOT NULL
              AND TRIM(older.serial_number) <> ''
        ");

        DB::connection('mysql')->table('ont_snapshots')
            ->whereNull('serial_number')
            ->orWhere('serial_number', '')
            ->delete();

        Schema::connection('mysql')->table('ont_snapshots', function ($table): void {
            $table->dropUnique('ont_position_unique');
            $table->dropIndex('ont_snapshots_serial_number_index');
        });

        DB::connection('mysql')->statement(
            'ALTER TABLE ont_snapshots MODIFY serial_number VARCHAR(255) NOT NULL'
        );

        Schema::connection('mysql')->table('ont_snapshots', function ($table): void {
            $table->unique('serial_number', 'ont_snapshots_serial_number_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::connection('mysql')->hasTable('ont_snapshots')) {
            return;
        }

        Schema::connection('mysql')->table('ont_snapshots', function ($table): void {
            $table->dropUnique('ont_snapshots_serial_number_unique');
        });

        // Position uniqueness is intentionally not restored: ONT identity is globally SN-based.
    }
};
