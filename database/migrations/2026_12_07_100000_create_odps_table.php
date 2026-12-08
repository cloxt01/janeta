<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ODP hasil impor KMZ masterplan. Satu baris = satu titik di peta.
        Schema::create('odps', function (Blueprint $table) {
            $table->id();
            // Kunci idempotensi impor: sha1(jalur folder | nama | koordinat).
            $table->string('source_hash', 40)->unique();
            $table->string('branch', 20)->nullable();        // DTI | BATAVIA (dari folder teratas KMZ)
            $table->string('rk', 40)->nullable();            // mis. JLN-DTI-B03
            $table->string('out_port', 20)->nullable();      // mis. "OUT 4" bila ada di jalur folder
            $table->string('cluster')->nullable();           // folder induk langsung dari folder ODP
            $table->string('kind', 10)->default('odp');      // odp | dp | tube
            $table->string('name')->nullable();              // null bila belum bernama
            $table->boolean('is_named')->default(false);
            $table->string('splitter', 10)->nullable();      // 1:8 | 1:16
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->text('folder_path');
            // Diisi nanti (pemetaan ke port PON).
            $table->string('olt_name')->nullable();
            $table->string('pon_port', 20)->nullable();      // frame/slot/port
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->index(['branch', 'cluster']);
            $table->index('is_named');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odps');
    }
};
