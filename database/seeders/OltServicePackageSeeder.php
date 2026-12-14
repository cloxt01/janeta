<?php

namespace Database\\Seeders;

use App\\Models\\Olt;
use Illuminate\\Database\\Seeder;
use Illuminate\\Support\\Facades\\DB;

class OltServicePackageSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['name' => 'Stater', 'service_id' => 10, 'ont_lineprofile_id' => 10, 'ont_srvprofile_id' => 10, 'gemport' => 10, 'vlan_id' => 100],
            ['name' => 'Basic', 'service_id' => 11, 'ont_lineprofile_id' => 11, 'ont_srvprofile_id' => 11, 'gemport' => 11, 'vlan_id' => 110],
            ['name' => 'Pro', 'service_id' => 12, 'ont_lineprofile_id' => 12, 'ont_srvprofile_id' => 12, 'gemport' => 12, 'vlan_id' => 120],
            ['name' => 'Lite', 'service_id' => 15, 'ont_lineprofile_id' => 15, 'ont_srvprofile_id' => 15, 'gemport' => 15, 'vlan_id' => 99],
            ['name' => 'Superlite', 'service_id' => 15, 'ont_lineprofile_id' => 15, 'ont_srvprofile_id' => 15, 'gemport' => 15, 'vlan_id' => 98],
        ];

        // Preserve konfigurasi package lama yang sebelumnya bersifat global.
        $legacyPackages = DB::table('olt_service_packages')
            ->whereNull('olt_id')
            ->get()
            ->keyBy('name');

        $olts = Olt::query()
            ->where('is_active', true)
            ->where('connection_type', 'ssh')
            ->where('ssh_enabled', true)
            ->get(['id']);

        foreach ($olts as $olt) {
            foreach ($defaults as $default) {
                $exists = DB::table('olt_service_packages')
                    ->where('olt_id', $olt->id)
                    ->where('name', $default['name'])
                    ->exists();

                // Seeder aman dijalankan ulang: konfigurasi spesifik OLT tidak ditimpa.
                if ($exists) {
                    continue;
                }

                $legacy = $legacyPackages->get($default['name']);
                $config = $legacy ? [
                    'service_id' => $legacy->service_id,
                    'ont_lineprofile_id' => $legacy->ont_lineprofile_id,
                    'ont_srvprofile_id' => $legacy->ont_srvprofile_id,
                    'gemport' => $legacy->gemport,
                    'vlan_id' => $legacy->vlan_id,
                    'is_active' => $legacy->is_active,
                ] : [
                    'service_id' => $default['service_id'],
                    'ont_lineprofile_id' => $default['ont_lineprofile_id'],
                    'ont_srvprofile_id' => $default['ont_srvprofile_id'],
                    'gemport' => $default['gemport'],
                    'vlan_id' => $default['vlan_id'],
                    'is_active' => true,
                ];

                DB::table('olt_service_packages')->insert([
                    'olt_id' => $olt->id,
                    'name' => $default['name'],
                    ...$config,
                ]);
            }
        }
    }
}
