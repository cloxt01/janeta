<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olt_provision_requests', function (Blueprint $table) {
            $table->string('customer_id', 50)->nullable()->change();
            $table->string('description', 100)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Do not silently truncate existing customer data on rollback.
        if (\Illuminate\Support\Facades\DB::table('olt_provision_requests')
            ->whereRaw('CHAR_LENGTH(customer_id) > 32 OR CHAR_LENGTH(description) > 32')->exists()) {
            throw new \RuntimeException('Existing provisioning identities exceed the old limit.');
        }
        Schema::table('olt_provision_requests', function (Blueprint $table) {
            $table->string('customer_id', 32)->nullable()->change();
            $table->string('description', 32)->nullable()->change();
        });
    }
};
