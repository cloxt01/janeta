<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olt_service_packages', function (Blueprint $table) {
            $table->dropUnique('olt_service_packages_name_unique');
            $table->foreignId('olt_id')->nullable()->after('id')
                ->constrained('olts')->nullOnDelete();
            $table->unique(['olt_id', 'name'], 'olt_service_packages_olt_name_unique');
        });

        Schema::table('olt_provision_requests', function (Blueprint $table) {
            $table->string('description', 32)->nullable()->after('customer_id');
        });
    }

    public function down(): void
    {
        Schema::table('olt_provision_requests', function (Blueprint $table) {
            $table->dropColumn('description');
        });

        Schema::table('olt_service_packages', function (Blueprint $table) {
            $table->dropUnique('olt_service_packages_olt_name_unique');
            $table->dropConstrainedForeignId('olt_id');
            $table->unique('name');
        });
    }
};
