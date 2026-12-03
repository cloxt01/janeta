<?php

namespace Database\Seeders;

use App\Models\Olt;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OltPortDescriptionSeeder extends Seeder
{
    public function run(): void
    {
        $portsByOlt = [
            'DUTA' => [
                1 => [
                    'DTI-DOLOMITE', 'DTI-ALEXANDRITE', 'DTI-GARNET', 'DTI-ALEXANDRITE|RUKO_JADE',
                    'DTI-AMBER', 'DTI-JADE', 'DTI-JADE', 'DTI-GARNET', 'DTI-ALEXANDRITE',
                    'DTI-CHRYSOCOLLA|DIAMOND', 'DTI-CHRYSOCOLLA', 'DTI-CHRYSOCOLLA',
                    'DTI-BERYL', 'DTI-BERYL', 'DTI-DOLOMITE', 'DTI-DOLOMITE',
                ],
                2 => [
                    'Link To Cluster Emerald', 'Link To Cluster Emerald', 'Link To Cluster Emerald',
                    'Link To Gebang Raya RW6 & RW16', 'Link To Gebang Raya RW6',
                    'Link To Gebang Raya RW16 & Jalan Kian Santang Line B', 'Link To Gatsu',
                    'Link To Gatsu', 'Link To Gatsu', 'Link To Gatsu', 'Link To Gatsu',
                    'Link To Gatsu', 'Link To Gatsu', 'Link To Taman Cibodas Line A',
                    'Link To Taman Cibodas Line A', 'Link To Taman Cibodas Line A',
                ],
                3 => [
                    'Link To Taman Cibodas Line A', 'Link To Taman Cibodas Line A',
                    'Link To Taman Cibodas Line A', 'Link To Taman Cibodas Line A & Arya Wangsakara',
                    'Link To Taman Cibodas Line B', 'Link To Taman Cibodas Line B',
                    'Link To Taman Cibodas Line B', 'Link To Taman Cibodas Line B',
                    'Link To Taman Cibodas Line B', 'Link To Taman Cibodas Line B',
                    'Link To Duta Sentoha', 'Link To Duta Sentoha', 'Link To Duta Sentoha',
                    'Link To Moh Toha', 'Link To Panorama Cibodas',
                    'Link To Panorama Cibodas & Orchid',
                ],
                4 => [
                    'Link To Orchid', 'Link To Orchid', 'Link To Moh Toha',
                    'Link To Garden City RW21', 'Link To Garden City RW21', 'Link To Wisma Harapan',
                    'Link To Jln_Kian Santang Line A', 'Link To Keroncong Permai',
                    'Link To Keroncong Permai', 'Link To Prabu Siliwangi',
                    'Link To Prabu Siliwangi', 'Link To Aryawangsakara',
                    'Link To Bugel Mas Indah', 'Link To Bugel Mas Indah',
                    'Link To Bugel Mas Indah', 'Link To Pondok Arum',
                ],
                5 => [
                    'Link To Pondok Arum', 'Link To Pondok Arum', 'Link To Pondok Arum',
                    'Link To Pondok Arum', 'Link To Pondok Arum', 'Link To Pondok Arum',
                    'Link To Pondok Arum', 'Link To Wisma Harapan',
                    'Link To Villa Tangerang RW13', 'Link To Villa Tangerang RW13',
                    'Link To Villa Tangerang RW13', 'Link To Taman Cibodas Sangiang',
                    'Link To Taman Cibodas Sangiang', 'Link To Taman Cibodas Sangiang',
                    'Link To Taman Cibodas Sangiang', 'Link To Taman Cibodas Sangiang',
                ],
                6 => [
                    'Link To Taman Cibodas Sangiang', 'Link To Taman Cibodas Sangiang',
                    'Link To Pabuaran Tumpeng', 'Link To Pabuaran Tumpeng',
                    'Link To Pabuaran Tumpeng', 'Link To Pabuaran Tumpeng',
                    'Link To PR Cluster AMARYLIS & BOUGENVILLE Dalam', 'Link To PR Cluster FILICYUM',
                    'Link To PR CLuster BOUGENVILLE Luar & CATLEYA', 'Link To PR Cluster EDELWEIS',
                    'Link To PR Cluster DAHLIA', 'Industri-Jatake', 'Industri-Jatake',
                    'Link to Villa Tangerang RW 08', 'Link to Villa Tangerang RW 08', null,
                ],
            ],
            'BATAVIA' => [
                1 => [
                    'Batavia_Cluster-Terrace', 'Batavia_Cluster-Terrace',
                    'Batavia_Cluster-Groove', 'Batavia_Cluster-Groove',
                    'Batavia_Cluster-Breeze', 'Batavia_Cluster-Breeze',
                    'Batavia_Cluster-Garden', 'Batavia_Cluster-Garden',
                    'Batavia_Cluster-Beryl', 'Batavia_Cluster-Beryl',
                    'Batavia_Cluster-Heigh', 'Batavia_Cluster-Heigh',
                    'Batavia_Cluster-Heigh&ICON', 'Batavia_Ruko-Arcade & Calista',
                    'Batavia_Cluster-Calista', 'Distribusi_Office-Batavia',
                ],
                2 => [
                    'GB2-Cluster_Sunda-Kelapa&Marunda', 'GB2-Cluster_Marunda&Ancol',
                    'ROYAL_BLOSSOM', 'Batavia_Cluster-Fiera', 'Batavia_Cluster-Fiera',
                    'Batavia_Cluster-Fiera', null, null, null, null, null, null, null, null, null, null,
                ],
            ],
        ];

        $olts = Olt::query()
            ->whereIn('name', array_keys($portsByOlt))
            ->get()
            ->keyBy('name');

        $missing = array_diff(array_keys($portsByOlt), $olts->keys()->all());
        if ($missing !== []) {
            throw new RuntimeException('OLT tidak ditemukan: '.implode(', ', $missing));
        }

        $now = now();
        $rows = [];
        foreach ($portsByOlt as $oltName => $slots) {
            foreach ($slots as $slot => $descriptions) {
                foreach ($descriptions as $port => $description) {
                    $rows[] = [
                        'olt_id' => $olts[$oltName]->id,
                        'frame' => 0,
                        'slot' => $slot,
                        'port' => $port,
                        'description' => $description,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        DB::table('olt_port_descriptions')->upsert(
            $rows,
            ['olt_id', 'frame', 'slot', 'port'],
            ['description', 'updated_at']
        );
    }
}
