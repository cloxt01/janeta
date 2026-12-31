<?php
use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('atlas_dp_connections', function (Blueprint $table) {
   $table->string('connection_type',12)->default('endpoint')->after('cable_id');
   $table->json('tap_coordinates')->nullable()->after('connection_type');
  });
 }
 public function down(): void {
  Schema::table('atlas_dp_connections', function (Blueprint $table) {
   $table->dropColumn(['connection_type','tap_coordinates']);
  });
 }
};