<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        $now = now();

        DB::connection('mysql')->table('permissions')->updateOrInsert(
            ['name' => 'customer.intelligence.view'],
            [
                'display_name' => 'Melihat Customer Intelligence 360°',
                'module' => 'Customer Intelligence',
                'description' => 'Melihat profil pelanggan, data Billing, ONT, downtime, incident, dan provisioning.',
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        $permissionId = DB::connection('mysql')->table('permissions')
            ->where('name', 'customer.intelligence.view')
            ->value('id');

        $roleIds = DB::connection('mysql')->table('roles')
            ->whereIn('name', ['admin', 'noc', 'customer-care'])
            ->pluck('id');

        $assignments = $roleIds->map(fn ($roleId): array => [
            'permission_id' => $permissionId,
            'role_id' => $roleId,
        ])->all();

        if ($assignments !== []) {
            DB::connection('mysql')->table('permission_role')->insertOrIgnore($assignments);
        }
    }

    public function down(): void
    {
        $permissionId = DB::connection('mysql')->table('permissions')
            ->where('name', 'customer.intelligence.view')
            ->value('id');

        if ($permissionId) {
            DB::connection('mysql')->table('permission_role')
                ->where('permission_id', $permissionId)
                ->delete();

            DB::connection('mysql')->table('permissions')
                ->where('id', $permissionId)
                ->delete();
        }
    }
};
