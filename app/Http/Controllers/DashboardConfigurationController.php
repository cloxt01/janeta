<?php

namespace App\\Http\\Controllers;

use App\\Models\\Role;
use App\\Models\\User;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\Rule;

class DashboardConfigurationController extends Controller
{
    private const WIDGETS = [
        'network-metrics' => ['title' => 'Network Summary', 'permission' => 'dashboard.view', 'group' => 'Overview'],
        'olt-fleet' => ['title' => 'OLT Directory', 'permission' => 'olt.view', 'group' => 'Port Topology'],
        'slot-directory' => ['title' => 'Slot Directory', 'permission' => 'olt.view', 'group' => 'Port Topology'],
        'port-directory' => ['title' => 'Port Directory', 'permission' => 'dashboard.view', 'group' => 'Port Topology'],
        'incident-intelligence' => ['title' => 'Incident Intelligence', 'permission' => 'incident.view', 'group' => 'Operations'],
        'recent-down-onts' => ['title' => 'Recent Offline ONT', 'permission' => 'dashboard.view', 'group' => 'Operations'],
        'olt-activity' => ['title' => 'OLT Activity', 'permission' => 'activity.olt.view', 'group' => 'Activity'],
        'mikrotik-monitoring' => ['title' => 'MikroTik Monitoring', 'permission' => 'router-mikrotik.view', 'group' => 'Network'],
    ];

    public function index()
    {
        abort_unless(auth()->user()->hasPermission('access.manage'), 403);
        $roles = Role::with('users')->orderBy('id')->get();
        $templates = DB::table('dashboard_templates')->orderBy('name')->get();
        $widgets = self::WIDGETS;

        $roleTemplates = DB::table('dashboard_role_templates')->get()->groupBy('role_id');
        $roleWidgets = DB::table('dashboard_role_widgets')->get()->groupBy('role_id');

        return view('dashboard.management.dashboards', compact('roles', 'templates', 'widgets', 'roleTemplates', 'roleWidgets'));
    }

    public function updateRole(Request $request, Role $role)
    {
        abort_unless(auth()->user()->hasPermission('access.manage'), 403);
        abort_if($role->name === 'super-admin', 403);

        $data = $request->validate([
            'templates' => ['nullable', 'array'],
            'templates.*' => ['integer', 'exists:dashboard_templates,id'],
            'default_template' => ['required', 'integer', 'exists:dashboard_templates,id'],
            'widgets' => ['nullable', 'array'],
            'widgets.*' => ['array'],
            'widgets.*.allowed' => ['nullable', 'boolean'],
            'widgets.*.required' => ['nullable', 'boolean'],
        ]);

        $templates = $data['templates'] ?? [];
        abort_unless(in_array((int) $data['default_template'], array_map('intval', $templates), true), 422, 'Template default harus termasuk template yang diizinkan.');

        DB::transaction(function () use ($role, $data, $templates) {
            DB::table('dashboard_role_templates')->where('role_id', $role->id)->delete();
            foreach ($templates as $templateId) {
                DB::table('dashboard_role_templates')->insert([
                    'role_id' => $role->id,
                    'template_id' => $templateId,
                    'is_default' => (int) $templateId === (int) $data['default_template'],
                    'allow_customization' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('dashboard_role_widgets')->where('role_id', $role->id)->delete();
            foreach (self::WIDGETS as $key => $definition) {
                $setting = $data['widgets'][$key] ?? [];
                DB::table('dashboard_role_widgets')->insert([
                    'role_id' => $role->id,
                    'widget_key' => $key,
                    'allowed' => (bool) ($setting['allowed'] ?? false),
                    'required' => (bool) ($setting['required'] ?? false),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return back()->with('success', 'Konfigurasi dashboard role berhasil disimpan.');
    }

    public function customize()
    {
        $user = auth()->user();
        $roleIds = $user->roles()->pluck('roles.id');
        $allowedTemplates = DB::table('dashboard_role_templates')
            ->join('dashboard_templates', 'dashboard_templates.id', '=', 'dashboard_role_templates.template_id')
            ->whereIn('dashboard_role_templates.role_id', $roleIds)
            ->select('dashboard_templates.*', 'dashboard_role_templates.is_default')
            ->get()
            ->unique('id')
            ->values();

        $allowedWidgets = DB::table('dashboard_role_widgets')
            ->whereIn('role_id', $roleIds)
            ->where('allowed', true)
            ->get()
            ->keyBy('widget_key');

        $preference = DB::table('user_dashboard_preferences')->where('user_id', $user->id)->first();
        $selectedTemplate = $preference?->template_id
            ?? $allowedTemplates->firstWhere('is_default', true)?->id
            ?? $allowedTemplates->first()?->id;

        return view('dashboard.customize', compact('allowedTemplates', 'allowedWidgets', 'preference', 'selectedTemplate'));
    }

    public function savePreference(Request $request)
    {
        $user = auth()->user();
        $roleIds = $user->roles()->pluck('roles.id')->all();
        $allowedTemplateIds = DB::table('dashboard_role_templates')->whereIn('role_id', $roleIds)->pluck('template_id')->unique()->all();
        $allowedWidgetKeys = DB::table('dashboard_role_widgets')->whereIn('role_id', $roleIds)->where('allowed', true)->pluck('widget_key')->unique()->all();

        $data = $request->validate([
            'template_id' => ['required', 'integer', Rule::in($allowedTemplateIds)],
            'widgets' => ['nullable', 'array'],
            'widgets.*' => ['string', Rule::in($allowedWidgetKeys)],
            'settings' => ['nullable', 'array'],
        ]);

        $required = DB::table('dashboard_role_widgets')
            ->whereIn('role_id', $roleIds)->where('required', true)->pluck('widget_key')->unique()->all();
        $widgets = array_values(array_unique(array_merge($required, $data['widgets'] ?? [])));

        DB::table('user_dashboard_preferences')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'template_id' => $data['template_id'],
                'widgets' => json_encode($widgets),
                'settings' => json_encode($data['settings'] ?? []),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return redirect()->route('dashboard')->with('success', 'Preferensi dashboard disimpan.');
    }
}
