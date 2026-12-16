<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        foreach (['ont_snapshots', 'ont_snapshots_log'] as $tableName) {
            if (! Schema::connection('mysql')->hasTable($tableName)) {
                continue;
            }

            Schema::connection('mysql')->table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::connection('mysql')->hasColumn($tableName, 'ont_rx_power_dbm')) {
                    $table->decimal('ont_rx_power_dbm', 8, 2)->nullable();
                }
                if (! Schema::connection('mysql')->hasColumn($tableName, 'ont_tx_power_dbm')) {
                    $table->decimal('ont_tx_power_dbm', 8, 2)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['ont_snapshots', 'ont_snapshots_log'] as $tableName) {
            if (! Schema::connection('mysql')->hasTable($tableName)) {
                continue;
            }

            $columns = array_values(array_filter(
                ['ont_rx_power_dbm', 'ont_tx_power_dbm'],
                fn (string $column): bool => Schema::connection('mysql')->hasColumn($tableName, $column)
            ));

            if ($columns !== []) {
                Schema::connection('mysql')->table($tableName, function (Blueprint $table) use ($columns): void {
                    $table->dropColumn($columns);
                });
            }
        }
    }
};
