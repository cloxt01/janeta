<?php

namespace Database\\Seeders;

use App\\Models\\HrisBrand;
use App\\Models\\HrisOnt;
use Illuminate\\Database\\Seeder;

class HrisOntSeeder extends Seeder
{
    public function run(): void
    {
        $brands = [
            'HUAWEI' => 'Huawei',
            'CDATA' => 'C-Data',
            'TPLINK' => 'TP-Link',
        ];

        $brandIds = [];

        foreach ($brands as $code => $name) {
            $brand = HrisBrand::updateOrCreate(
                ['code' => $code],
                ['name' => $name],
            );

            $brandIds[$code] = $brand->id;
        }

        $models = [
            // Huawei
            ['type' => 'EG8021V5', 'brand' => 'HUAWEI', 'dual_band' => true],
            ['type' => 'EG8141H5', 'brand' => 'HUAWEI', 'dual_band' => false],
            ['type' => 'EG8245H5', 'brand' => 'HUAWEI', 'dual_band' => false],
            ['type' => 'HG8145V5', 'brand' => 'HUAWEI', 'dual_band' => false],

            // C-Data
            ['type' => 'FD511GD', 'brand' => 'CDATA', 'dual_band' => true],
            ['type' => 'FD511GD-F552', 'brand' => 'CDATA', 'dual_band' => true],
            ['type' => 'FD514GD-R460', 'brand' => 'CDATA', 'dual_band' => true],

            // TP-Link
            ['type' => 'XC220-G3', 'brand' => 'TPLINK', 'dual_band' => true],
        ];

        foreach ($models as $model) {
            HrisOnt::updateOrCreate(
                ['type' => $model['type']],
                [
                    'brand_id' => $brandIds[$model['brand']],
                    'dual_band' => $model['dual_band'],
                ],
            );
        }
    }
}
