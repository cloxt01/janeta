<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('atlas_dp_connections', function(Blueprint $t) {
   $t->id(); $t->unsignedBigInteger('dp_feature_id'); $t->unsignedBigInteger('cable_id');
   $t->unsignedInteger('core_number')->nullable(); $t->string('direction',12);
   $t->string('splitter',30)->nullable(); $t->unsignedInteger('port_number')->nullable();
   $t->string('notes',1000)->nullable(); $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps();
   $t->index(['dp_feature_id','cable_id']); $t->foreign('cable_id')->references('id')->on('atlas_cables')->cascadeOnDelete();
  });
 }
 public function down(): void { Schema::dropIfExists('atlas_dp_connections'); }
};
