<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OltServicePackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            // OLT 1
            ['olt_id' => 1, 'name' => 'Starter', 'ont_lineprofile_id' => 10, 'ont_srvprofile_id' => 10, 'gemport' => 10, 'vlan_id' => 100],
            ['olt_id' => 1, 'name' => 'Basic', 'ont_lineprofile_id' => 11, 'ont_srvprofile_id' => 11, 'gemport' => 11, 'vlan_id' => 110],
            ['olt_id' => 1, 'name' => 'Pro', 'ont_lineprofile_id' => 12, 'ont_srvprofile_id' => 12, 'gemport' => 12, 'vlan_id' => 120],
            ['olt_id' => 1, 'name' => 'Lite', 'ont_lineprofile_id' => 15, 'ont_srvprofile_id' => 15, 'gemport' => 15, 'vlan_id' => 99],
            ['olt_id' => 1, 'name' => 'Superlite', 'ont_lineprofile_id' => 15, 'ont_srvprofile_id' => 15, 'gemport' => 19, 'vlan_id' => 98],
            ['olt_id' => 1, 'name' => 'Business_Standard', 'ont_lineprofile_id' => 13, 'ont_srvprofile_id' => 13, 'gemport' => 13, 'vlan_id' => 130],
            ['olt_id' => 1, 'name' => 'Business_Premium', 'ont_lineprofile_id' => 14, 'ont_srvprofile_id' => 14, 'gemport' => 14, 'vlan_id' => 140],
            ['olt_id' => 1, 'name' => 'Business_Pro', 'ont_lineprofile_id' => 17, 'ont_srvprofile_id' => 17, 'gemport' => 17, 'vlan_id' => 170],

            // OLT 2
            ['olt_id' => 2, 'name' => 'Starter', 'ont_lineprofile_id' => 20, 'ont_srvprofile_id' => 20, 'gemport' => 20, 'vlan_id' => 200],
            ['olt_id' => 2, 'name' => 'Basic', 'ont_lineprofile_id' => 21, 'ont_srvprofile_id' => 21, 'gemport' => 21, 'vlan_id' => 210],
            ['olt_id' => 2, 'name' => 'Pro', 'ont_lineprofile_id' => 22, 'ont_srvprofile_id' => 22, 'gemport' => 22, 'vlan_id' => 220],
            ['olt_id' => 2, 'name' => 'Lite', 'ont_lineprofile_id' => 19, 'ont_srvprofile_id' => 19, 'gemport' => 19, 'vlan_id' => 199],
            ['olt_id' => 2, 'name' => 'Superlite', 'ont_lineprofile_id' => null, 'ont_srvprofile_id' => null, 'gemport' => null, 'vlan_id' => null],
            ['olt_id' => 2, 'name' => 'Business_Standard', 'ont_lineprofile_id' => 24, 'ont_srvprofile_id' => 24, 'gemport' => 24, 'vlan_id' => 240],
            ['olt_id' => 2, 'name' => 'Business_Premium', 'ont_lineprofile_id' => 25, 'ont_srvprofile_id' => 25, 'gemport' => 25, 'vlan_id' => 250],
            ['olt_id' => 2, 'name' => 'Business_Pro', 'ont_lineprofile_id' => 26, 'ont_srvprofile_id' => 26, 'gemport' => 26, 'vlan_id' => 260],
        ];

        foreach ($packages as $package) {
            $oltId = $package['olt_id'];
            $name = $package['name'];

            // VLAN is required by the table. Do not insert an incomplete package
            // or overwrite an existing VLAN with null until its OLT mapping is defined.
            if ($package['vlan_id'] === null) {
                continue;
            }

            $values = [
                'ont_lineprofile_id' => $package['ont_lineprofile_id'],
                'ont_srvprofile_id' => $package['ont_srvprofile_id'],
                'gemport' => $package['gemport'],
                'vlan_id' => $package['vlan_id'],
                'is_active' => true,
            ];

            // Preserve existing optional profile values when the mapping is unknown.
            $values = array_filter(
                $values,
                fn ($value, $key) => $key === 'is_active' || $value !== null,
                ARRAY_FILTER_USE_BOTH
            );

            DB::table('olt_service_packages')->updateOrInsert(
                ['olt_id' => $oltId, 'name' => $name],
                $values
            );
        }
    }
}
