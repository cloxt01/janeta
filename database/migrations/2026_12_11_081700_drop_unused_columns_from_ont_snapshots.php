<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    private array $columns = [
        'config_state',
        'match_state',
        'line_profile',
        'service_profile',
        'serial_text',
        'ont_sw_version',
        'ip_address',
        'cpu_percent',
        'memory_percent',
        'temperature_c',
        'online_duration',
        'detail_scraped_at',
    ];

    public function up(): void
    {
        $existing = array_values(array_filter(
            $this->columns,
            fn (string $column): bool => Schema::connection('mysql')->hasColumn('ont_snapshots', $column)
        ));

        if ($existing !== []) {
            Schema::connection('mysql')->table('ont_snapshots', function (Blueprint $table) use ($existing): void {
                $table->dropColumn($existing);
            });
        }
    }

    public function down(): void
    {
        $missing = array_values(array_filter(
            $this->columns,
            fn (string $column): bool => ! Schema::connection('mysql')->hasColumn('ont_snapshots', $column)
        ));

        if ($missing === []) {
            return;
        }

        Schema::connection('mysql')->table('ont_snapshots', function (Blueprint $table) use ($missing): void {
            foreach ($missing as $column) {
                match ($column) {
                    'config_state', 'match_state', 'line_profile', 'service_profile',
                    'serial_text', 'ont_sw_version', 'ip_address', 'online_duration'
                        => $table->string($column)->nullable(),
                    'cpu_percent', 'memory_percent' => $table->unsignedTinyInteger($column)->nullable(),
                    'temperature_c' => $table->decimal($column)->nullable(),
                    'detail_scraped_at' => $table->dateTime($column)->nullable(),
                };
            }
        });
    }
};
