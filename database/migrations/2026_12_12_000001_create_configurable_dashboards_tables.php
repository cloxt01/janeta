<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('dashboard_role_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->constrained('dashboard_templates')->cascadeOnDelete();
            $table->boolean('is_default')->default(false);
            $table->boolean('allow_customization')->default(true);
            $table->timestamps();
            $table->unique(['role_id', 'template_id']);
        });

        Schema::create('dashboard_role_widgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->string('widget_key', 80);
            $table->boolean('allowed')->default(false);
            $table->boolean('required')->default(false);
            $table->timestamps();
            $table->unique(['role_id', 'widget_key']);
        });

        Schema::create('user_dashboard_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('dashboard_templates')->nullOnDelete();
            $table->json('widgets')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });


    }

    public function down(): void
    {
        Schema::dropIfExists('user_dashboard_preferences');
        Schema::dropIfExists('dashboard_role_widgets');
        Schema::dropIfExists('dashboard_role_templates');
        Schema::dropIfExists('dashboard_templates');
    }
};
