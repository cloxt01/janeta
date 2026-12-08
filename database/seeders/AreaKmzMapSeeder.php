<?php

namespace Database\Seeders;

use App\Models\AreaKmzMap;
use Illuminate\Database\Seeder;

/**
 * Pemetaan awal tbl_area (billing) -> folder KMZ masterplan 05-10-2026.
 *
 * confidence:
 *   high   = nama area sama/hampir sama dengan folder KMZ
 *   review = kemungkinan besar benar tapi perlu dicek manusia
 *   none   = tidak ditemukan di KMZ ini (mungkin belum dibangun / ada di file lain)
 *
 * Baris yang sudah di-set confirmed = true TIDAK ditimpa seeder ini.
 */
class AreaKmzMapSeeder extends Seeder
{
    /** [area_id, area_name, branch, kmz_hint, confidence] */
    private const AREAS = [
        [1,  'DUTA_INDAH_RESIDENCE',              'DTI',     'Duta Indah',          'high'],
        [2,  'TAMAN_GEBANG',                      'DTI',     'Taman Gebang',        'review'],
        [4,  'JL_GATOT_SUBROTO',                  'DTI',     'Gatsu',               'review'],
        [8,  'KERONCONG_PERMAI',                  'DTI',     null,                  'none'],
        [13, 'PABUARAN_RESIDENCE',                'DTI',     'Pabuaran Residence',  'high'],
        [14, 'GRAND_BATAVIA',                     'BATAVIA', 'GrandBatavia',        'review'],
        [15, 'ROYAL_BATAVIA',                     'BATAVIA', 'Royal Batavia',       'high'],
        [18, 'JL_PRABU_KIANSANTANG',              'DTI',     'Kian Santang',        'review'],
        [19, 'UWUNG_JAYA_TAMAN_CIBODAS',          'DTI',     'Taman Cibodas Uwung', 'review'],
        [23, 'KAWASAN_BISNIS_DUTA_INDAH_SENTOHA', 'DTI',     'Duta Indah Sentoha',  'high'],
        [33, 'BUGEL_MAS_INDAH',                   'DTI',     'Bugel Mas Indah',     'high'],
        [34, 'PONDOK_ARUM',                       'DTI',     'Pondok Arum',         'high'],
        [35, 'PANORAMA_CIBODAS',                  'DTI',     'Panorama Cibodas',    'high'],
        [36, 'GARDEN_CITY_RESIDENCE',             'DTI',     'Garden City',         'review'],
        [37, 'VILLA_TANGERANG',                   'DTI',     'Villa Tangerang',     'high'],
        [38, 'WISMA_HARAPAN',                     'DTI',     'Wisma Harapan',       'high'],
        [39, 'SANGIANG_JAYA_TAMAN_CIBODAS',       'DTI',     'Tamci Sangiang',      'review'],
        [42, 'KAWASAN_INDUSTRI_MEKAR_JAYA',       'DTI',     null,                  'none'],
        [43, 'JL_ARYA_KAMUNING',                  'DTI',     null,                  'none'],
        [44, 'GRIYA_SANGIANG_MAS',                'DTI',     null,                  'none'],
        [48, 'JL_MOH_TOHA',                       'DTI',     'Mtoha',               'review'],
        [50, 'JL_ARIA_SANTIKA',                   'DTI',     null,                  'none'],
        [51, 'JL_ARYA_WANGSAKARA',                'DTI',     'Aryawangsakarya',     'high'],
        [53, 'GRIYA_JATIUWUNG',                   'DTI',     null,                  'none'],
        [54, 'ORCHID_PARK_RESIDENCE',             'DTI',     'Orchid',              'review'],
        [55, 'JL_PRABU_SILIWANGI',                'DTI',     null,                  'none'],
        [57, 'JL_BENUA_INDAH',                    'DTI',     null,                  'none'],
        [58, 'TAMAN_DANAU_INDAH',                 'DTI',     null,                  'none'],
        [60, 'GRAHA_TELUK_JAKARTA',               null,      null,                  'none'],
        [61, 'GRAND_BATAVIA_2',                   'BATAVIA', 'GrandBatavia2',       'review'],
        [62, 'MAYAPADA_TOWER_1',                  null,      null,                  'none'],
    ];

    public function run(): void
    {
        foreach (self::AREAS as [$id, $name, $branch, $hint, $confidence]) {
            $existing = AreaKmzMap::where('area_id', $id)->whereNull('sub_area_id')->first();

            if ($existing?->confirmed) {
                continue;
            }

            AreaKmzMap::updateOrCreate(
                ['area_id' => $id, 'sub_area_id' => null],
                [
                    'area_name' => $name,
                    'branch' => $branch,
                    'kmz_hint' => $hint,
                    'confidence' => $confidence,
                ]
            );
        }
    }
}
