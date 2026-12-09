<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OltServicePackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            ['name' => 'Stater',    'service_id' => 10, 'vlan_id' => 100],
            ['name' => 'Basic',     'service_id' => 11, 'vlan_id' => 110],
            ['name' => 'Pro',       'service_id' => 12, 'vlan_id' => 120],
            ['name' => 'Lite',      'service_id' => 15, 'vlan_id' => 99],
            ['name' => 'Superlite', 'service_id' => 15, 'vlan_id' => 98],
        ];

        foreach ($packages as $p) {
            // idempotent: aman dijalankan berulang
            DB::table('olt_service_packages')->updateOrInsert(
                ['name' => $p['name']],
                ['service_id' => $p['service_id'], 'vlan_id' => $p['vlan_id'], 'is_active' => 1]
            );
        }
    }
}