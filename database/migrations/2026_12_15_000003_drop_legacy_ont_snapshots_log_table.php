<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection('mysql')->dropIfExists('ont_snapshots_log');
    }

    public function down(): void
    {
        // The legacy per-scrape log table is intentionally retired and is not recreated.
    }
};
