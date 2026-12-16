<?php

namespace Database\\Seeders;

use Illuminate\\Database\\Seeder;
use Illuminate\\Support\\Facades\\DB;

class OltRemotePackageSeeder extends Seeder
{
    public function run(): void
    {
        // Remote/WAN access: OLT ID 1 uses GEM 20; OLT ID 2 uses GEM 10.
        $configs = [
            1 => ['vlan_id' => 126, 'gemport' => 20],
            2 => ['vlan_id' => 126, 'gemport' => 10],
        ];

        foreach ($configs as $oltId => $config) {
            if (!DB::table('olts')->where('id', $oltId)->exists()) {
                continue;
            }

            DB::table('olt_remote_packages')->updateOrInsert(
                ['olt_id' => $oltId],
                [
                    'vlan_id' => $config['vlan_id'],
                    'gemport' => $config['gemport'],
                    'ip_mode' => 'dhcp',
                    'priority' => 5,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }
}
