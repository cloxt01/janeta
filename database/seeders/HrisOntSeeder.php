<?php

namespace Database\Seeders;

use App\Models\HrisBrand;
use App\Models\HrisOnt;
use Illuminate\Database\Seeder;

class HrisOntSeeder extends Seeder
{
    public function run(): void
    {
        $brands = [
            'HWTC' => 'Huawei',
            'CDTC' => 'C-Data',
            'TPLG' => 'TP-Link',
        ];

        $brandIds = [];

        foreach ($brands as $code => $name) {
            $brand = HrisBrand::where('code', $code)->first();

            if (!$brand) {
                $brand = HrisBrand::where('name', $name)->first();
            }

            if (!$brand) {
                $brand = new HrisBrand();
            }

            $brand->name = $name;
            $brand->code = $code;
            $brand->save();

            $brandIds[$code] = $brand->id;
        }

        $models = [
            // Huawei
            ['type' => 'EG8021V5', 'brand' => 'HWTC', 'dual_band' => true],
            ['type' => 'EG8141H5', 'brand' => 'HWTC', 'dual_band' => false],
            ['type' => 'EG8245H5', 'brand' => 'HWTC', 'dual_band' => false],
            ['type' => 'HG8145V5', 'brand' => 'HWTC', 'dual_band' => false],

            // C-Data
            ['type' => 'FD511GD', 'brand' => 'CDTC', 'dual_band' => true],
            ['type' => 'FD511GD-F552', 'brand' => 'CDTC', 'dual_band' => true],
            ['type' => 'FD514GD-R460', 'brand' => 'CDTC', 'dual_band' => true],

            // TP-Link
            ['type' => 'XC220-G3', 'brand' => 'TPLG', 'dual_band' => true],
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
