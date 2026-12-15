<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incident_customers', function (Blueprint $table): void {
            $table->string('billing_fullname', 100)->nullable()->after('customer_id');
            $table->text('billing_address')->nullable()->after('billing_fullname');
            $table->string('billing_branch_id', 50)->nullable()->after('billing_address');
            $table->unsignedBigInteger('billing_area_id')->nullable()->after('billing_branch_id');
            $table->string('billing_area_name', 100)->nullable()->after('billing_area_id');
            $table->unsignedBigInteger('billing_sub_area_id')->nullable()->after('billing_area_name');
            $table->string('billing_sub_area_name', 100)->nullable()->after('billing_sub_area_id');
            $table->index(['incident_id', 'billing_area_id'], 'incident_customers_area_index');
            $table->index(['incident_id', 'billing_sub_area_id'], 'incident_customers_sub_area_index');
        });
    }

    public function down(): void
    {
        Schema::table('incident_customers', function (Blueprint $table): void {
            $table->dropIndex('incident_customers_area_index');
            $table->dropIndex('incident_customers_sub_area_index');
            $table->dropColumn([
                'billing_fullname',
                'billing_address',
                'billing_branch_id',
                'billing_area_id',
                'billing_area_name',
                'billing_sub_area_id',
                'billing_sub_area_name',
            ]);
        });
    }
};
