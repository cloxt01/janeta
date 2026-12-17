<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection('mysql')->table('ont_snapshot_histories', function (Blueprint $table): void {
            $table->string('customer_id', 50)->nullable()->after('serial_number');
            $table->index('customer_id', 'ont_history_customer_id_index');
        });

        DB::connection('mysql')->table('ont_snapshot_histories')
            ->whereNull('customer_id')
            ->whereNotNull('snapshot_data')
            ->update([
                'customer_id' => DB::raw(
                    "NULLIF(JSON_UNQUOTE(JSON_EXTRACT(snapshot_data, '$.customer_id')), '')"
                ),
            ]);
    }

    public function down(): void
    {
        Schema::connection('mysql')->table('ont_snapshot_histories', function (Blueprint $table): void {
            $table->dropIndex('ont_history_customer_id_index');
            $table->dropColumn('customer_id');
        });
    }
};
