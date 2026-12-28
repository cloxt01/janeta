<?php

namespace App\Services;

use App\Models\Olt;
use App\Models\OltPortDescription;
use Illuminate\Support\Facades\DB;

/**
 * Resolves the persisted ONT -> GPON port -> RK -> OLT -> branch path.
 * Uses the JANETA connection for mappings and the billing connection for radius data.
 */
class OntTopologyResolver
{
    public function resolve(array $ont): array
    {
        $empty = [
            'distribution' => null,
            'rk' => null,
            'olt' => null,
            'branch' => null,
            'mapping_status' => 'unavailable',
        ];

        try {
            $oltName = trim((string) ($ont['olt'] ?? ''));
            $frame = $ont['frame'] ?? null;
            $slot = $ont['slot'] ?? null;
            $port = $ont['port'] ?? null;

            if ($oltName === '' || $frame === null || $slot === null || $port === null) {
                return $empty;
            }

            $olt = Olt::query()
                ->whereRaw('UPPER(name) = ?', [strtoupper($oltName)])
                ->first(['id', 'name', 'branch_id']);

            if (! $olt) {
                return $empty;
            }

            $mapping = OltPortDescription::query()
                ->where('olt_id', $olt->id)
                ->where('frame', $frame)
                ->where('slot', $slot)
                ->where('port', $port)
                ->first(['rk_id', 'description']);

            $branch = null;
            if ($olt->branch_id !== null) {
                $branchRow = DB::connection('billing')->table('hris_branch')
                    ->where('id', $olt->branch_id)
                    ->first(['id', 'branch_name']);

                if ($branchRow) {
                    $branch = [
                        'id' => (int) $branchRow->id,
                        'name' => $branchRow->branch_name,
                    ];
                }
            }

            if (! $mapping || $mapping->rk_id === null) {
                return [
                    'distribution' => $mapping?->description,
                    'rk' => null,
                    'olt' => ['id' => (int) $olt->id, 'name' => $olt->name],
                    'branch' => $branch,
                    'mapping_status' => 'port_unmapped',
                ];
            }

            $rkRow = DB::connection('billing')->table('tbl_rk')
                ->where('id', $mapping->rk_id)
                ->first(['id', 'rk_name', 'id_olt', 'id_spop', 'longitude', 'latitude', 'lokasi']);

            if (! $rkRow || (int) $rkRow->id_olt !== (int) $olt->id) {
                return [
                    'distribution' => $mapping->description,
                    'rk' => null,
                    'rk_id' => (int) $mapping->rk_id,
                    'olt' => ['id' => (int) $olt->id, 'name' => $olt->name],
                    'branch' => $branch,
                    'mapping_status' => $rkRow ? 'olt_mismatch' : 'billing_rk_missing',
                ];
            }

            return [
                'distribution' => $mapping->description,
                'rk' => [
                    'id' => (int) $rkRow->id,
                    'name' => $rkRow->rk_name,
                    'id_spop' => (int) $rkRow->id_spop,
                    'location' => $rkRow->lokasi,
                    'longitude' => (float) $rkRow->longitude,
                    'latitude' => (float) $rkRow->latitude,
                ],
                'olt' => ['id' => (int) $olt->id, 'name' => $olt->name],
                'branch' => $branch,
                'mapping_status' => 'connected',
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return $empty;
        }
    }
}
