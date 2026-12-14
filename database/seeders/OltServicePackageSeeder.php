<?php

namespace Database\Seeders;

use App\Models\Olt;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OltServicePackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            [
                'name' => 'Stater',
                'service_id' => 10,
                'ont_lineprofile_id' => 10,
                'ont_srvprofile_id' => 10,
                'gemport' => 10,
                'vlan_id' => 100,
            ],
            [
                'name' => 'Basic',
                'service_id' => 11,
                'ont_lineprofile_id' => 11,
                'ont_srvprofile_id' => 11,
                'gemport' => 11,
                'vlan_id' => 110,
            ],
            [
                'name' => 'Pro',
                'service_id' => 12,
                'ont_lineprofile_id' => 12,
                'ont_srvprofile_id' => 12,
                'gemport' => 12,
                'vlan_id' => 120,
            ],
            [
                'name' => 'Lite',
                'service_id' => 15,
                'ont_lineprofile_id' => 15,
                'ont_srvprofile_id' => 15,
                'gemport' => 15,
                'vlan_id' => 99,
            ],
            [
                'name' => 'Superlite',
                'service_id' => 15,
                'ont_lineprofile_id' => 15,
                'ont_srvprofile_id' => 15,
                'gemport' => 15,
                'vlan_id' => 98,
            ],
        ];

        foreach (Olt::query()->where('is_active', true)->get(['id']) as $olt) {
            foreach ($packages as $package) {
                DB::table('olt_service_packages')->updateOrInsert(
                    ['olt_id' => $olt->id, 'name' => $package['name']],
                    [
                    'service_id' => $package['service_id'],
                    'ont_lineprofile_id' => $package['ont_lineprofile_id'],
                    'ont_srvprofile_id' => $package['ont_srvprofile_id'],
                    'gemport' => $package['gemport'],
                    'vlan_id' => $package['vlan_id'],
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
