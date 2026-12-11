<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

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

        DB::table('dashboard_templates')->insert([
            ['name' => 'Network Overview', 'slug' => 'network-overview', 'description' => 'Ringkasan kondisi jaringan dan fleet OLT.', 'is_system' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Port Monitoring', 'slug' => 'port-monitoring', 'description' => 'Fokus pada OLT, slot, port, dan kesehatan ONT.', 'is_system' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Incident Operations', 'slug' => 'incident-operations', 'description' => 'Fokus pada incident dan ONT offline.', 'is_system' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'NOC Operations', 'slug' => 'noc-operations', 'description' => 'Ringkasan operasional jaringan.', 'is_system' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $templates = DB::table('dashboard_templates')->pluck('id', 'slug');
        $widgets = ['network-metrics', 'olt-fleet', 'slot-directory', 'port-directory', 'incident-intelligence', 'recent-down-onts', 'olt-activity', 'mikrotik-monitoring'];
        foreach (DB::table('roles')->where('name', '<>', 'super-admin')->get() as $role) {
            $default = match ($role->name) {
                'operator' => $templates['port-monitoring'],
                'viewer' => $templates['network-overview'],
                default => $templates['noc-operations'],
            };
            $allowedTemplates = match ($role->name) {
                'operator' => [$templates['port-monitoring'], $templates['network-overview']],
                'viewer' => [$templates['network-overview']],
                default => array_values($templates->all()),
            };
            foreach ($allowedTemplates as $templateId) {
                DB::table('dashboard_role_templates')->insert([
                    'role_id' => $role->id, 'template_id' => $templateId,
                    'is_default' => $templateId === $default, 'allow_customization' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            foreach ($widgets as $widget) {
                $allowed = ! in_array($widget, ['olt-activity', 'mikrotik-monitoring'], true)
                    || in_array($role->name, ['admin'], true);
                DB::table('dashboard_role_widgets')->insert([
                    'role_id' => $role->id, 'widget_key' => $widget,
                    'allowed' => $allowed, 'required' => $widget === 'network-metrics',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_dashboard_preferences');
        Schema::dropIfExists('dashboard_role_widgets');
        Schema::dropIfExists('dashboard_role_templates');
        Schema::dropIfExists('dashboard_templates');
    }
};
