<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    /**
     * Optical dan WAN hanya dibutuhkan saat ONT Lookup realtime.
     * Snapshot bulk dan histori di database utama tidak lagi menyimpan nilai tersebut.
     */
    private const UNUSED_COLUMNS = [
        'wan_ip_address',
        'ont_rx_power_dbm',
        'ont_tx_power_dbm',
        'olt_rx_power_dbm',
        'bias_ma',
        'voltage_v',
        'last_optical_at',
    ];

    public function up(): void
    {
        $schema = Schema::connection('mysql');

        foreach (['ont_snapshots', 'ont_snapshots_log'] as $tableName) {
            $columns = array_values(array_filter(
                self::UNUSED_COLUMNS,
                fn (string $column): bool => $schema->hasColumn($tableName, $column)
            ));

            if ($columns === []) {
                continue;
            }

            $schema->table($tableName, function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    public function down(): void
    {
        // Data optical/WAN historis yang sudah dihapus tidak dapat dipulihkan.
        $schema = Schema::connection('mysql');

        foreach (['ont_snapshots', 'ont_snapshots_log'] as $tableName) {
            $missing = array_values(array_filter(
                self::UNUSED_COLUMNS,
                fn (string $column): bool => ! $schema->hasColumn($tableName, $column)
            ));

            if ($missing === []) {
                continue;
            }

            $schema->table($tableName, function (Blueprint $table) use ($missing): void {
                foreach ($missing as $column) {
                    if ($column === 'wan_ip_address') {
                        $table->string($column, 45)->nullable();
                    } elseif ($column === 'last_optical_at') {
                        $table->dateTime($column)->nullable();
                    } else {
                        $table->decimal($column)->nullable();
                    }
                }
            });
        }
    }
};
