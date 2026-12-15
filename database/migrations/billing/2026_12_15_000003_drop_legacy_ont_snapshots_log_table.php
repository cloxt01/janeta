<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'billing';

    public function up(): void
    {
        Schema::connection('billing')->dropIfExists('ont_snapshots_log');
    }

    public function down(): void
    {
        // Legacy per-scrape history is retired and will not be recreated.
    }
};
