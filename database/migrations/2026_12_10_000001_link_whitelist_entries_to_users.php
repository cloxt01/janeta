<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('whitelist_entries', function (Blueprint $table) {
            $table->foreignId('user_id')
                ->nullable()
                ->index()
                ->constrained()
                ->nullOnDelete();
        });

        Schema::table('whitelist_entries', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('whitelist_entries', function (Blueprint $table) {
            $table->dropIndex('whitelist_entries_user_id_index');
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
            $table->string('role')->default('user');
        });
    }
};
