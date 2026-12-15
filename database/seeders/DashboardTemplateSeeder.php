<?php

namespace Database\\Seeders;

use Illuminate\\Database\\Seeder;
use Illuminate\\Support\\Facades\\DB;

class DashboardTemplateSeeder extends Seeder
{
    /**
     * System dashboard templates and the default role composition.
     *
     * Safe to run repeatedly: templates and pivots are upserted by their
     * natural keys, so existing IDs and user preferences remain intact.
     */
    public function run(): void
    {
        $now = now();

        $templates = [
            'network-overview' => [
                'name' => 'Network Overview',
                'description' => 'Ringkasan kondisi jaringan dan fleet OLT.',
            ],
            'port-monitoring' => [
                'name' => 'Port Monitoring',
                'description' => 'Fokus pada OLT, slot, port, dan kesehatan ONT.',
            ],
            'incident-operations' => [
                'name' => 'Incident Operations',
                'description' => 'Fokus pada penanganan gangguan dan ONT offline.',
            ],
            'noc-operations' => [
                'name' => 'NOC Operations',
                'description' => 'Workspace lengkap untuk operasional Network Operation Center.',
            ],
        ];

        $templateIds = [];
        foreach ($templates as $slug => $attributes) {
            DB::table('dashboard_templates')->updateOrInsert(
                ['slug' => $slug],
                [
                    'name' => $attributes['name'],
                    'description' => $attributes['description'],
                    'is_system' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );

            $templateIds[$slug] = DB::table('dashboard_templates')
                ->where('slug', $slug)
                ->value('id');
        }

        $widgets = [
            'network-metrics',
            'port-topology',
            'olt-fleet',
            'recent-down-onts',
        ];

        $roles = DB::table('roles')->get();
        foreach ($roles as $role) {
            // Customer Care gets a focused offline-ONT workspace only.
            $allowedTemplateSlugs = $role->name === 'customer-care'
                ? ['incident-operations']
                : array_keys($templates);

            $defaultSlug = $role->name === 'customer-care'
                ? 'incident-operations'
                : ($role->name === 'noc' ? 'noc-operations' : 'network-overview');

            $allowedTemplateIds = array_map(
                fn (string $slug) => (int) $templateIds[$slug],
                $allowedTemplateSlugs
            );

            DB::table('dashboard_role_templates')
                ->where('role_id', $role->id)
                ->whereNotIn('template_id', $allowedTemplateIds)
                ->delete();

            foreach ($allowedTemplateSlugs as $slug) {
                DB::table('dashboard_role_templates')->updateOrInsert(
                    [
                        'role_id' => $role->id,
                        'template_id' => $templateIds[$slug],
                    ],
                    [
                        'is_default' => $slug === $defaultSlug,
                        'allow_customization' => $role->name !== 'customer-care',
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }

            // NOC (and administrators) can use every currently registered widget.
            // Customer Care sees only Recent Offline ONT, and it is mandatory.
            foreach ($widgets as $widgetKey) {
                $isCustomerCareWidget = $role->name === 'customer-care'
                    && $widgetKey === 'recent-down-onts';
                $allowed = $role->name !== 'customer-care' || $isCustomerCareWidget;

                DB::table('dashboard_role_widgets')->updateOrInsert(
                    [
                        'role_id' => $role->id,
                        'widget_key' => $widgetKey,
                    ],
                    [
                        'allowed' => $allowed,
                        'required' => $isCustomerCareWidget,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }

            DB::table('dashboard_role_widgets')
                ->where('role_id', $role->id)
                ->whereNotIn('widget_key', $widgets)
                ->delete();
        }
    }
}
