<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olts', function (Blueprint $table): void {
            // References hris_branch.id on the separate Billing connection.
            // No cross-database foreign key is created.
            $table->unsignedBigInteger('branch_id')->nullable()->after('name');
            $table->index('branch_id', 'olts_branch_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('olts', function (Blueprint $table): void {
            $table->dropIndex('olts_branch_id_index');
            $table->dropColumn('branch_id');
        });
    }
};
