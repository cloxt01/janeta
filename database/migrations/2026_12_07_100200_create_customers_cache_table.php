<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Salinan minimal data pelanggan untuk pemetaan ONT -> ODP.
        // SENGAJA tidak menyimpan nama, telepon, email, password, maupun VA.
        Schema::create('customers_cache', function (Blueprint $table) {
            $table->id();
            $table->string('customer_id')->unique();
            $table->string('kode_isp')->nullable()->index();
            $table->unsignedInteger('branch_id')->nullable();
            $table->unsignedInteger('area_id')->nullable()->index();
            $table->unsignedInteger('sub_area_id')->nullable()->index();
            $table->string('status_customer', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('jalan')->nullable();
            $table->string('blok', 20)->nullable();
            $table->string('nomor', 20)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['sub_area_id', 'jalan', 'blok']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers_cache');
    }
};
