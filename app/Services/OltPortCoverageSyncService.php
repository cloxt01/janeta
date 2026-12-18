<?php

namespace App\Services;

use App\Models\Olt;
use App\Models\OltPortCoverageSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class OltPortCoverageSyncService
{
    /**
     * Refresh only ports confirmed by the scraper as successfully scanned.
     * Customer and geographic data are read from the existing billing connection.
     */
    public function syncScannedPorts(Olt $olt, array $scannedPorts, bool $replaceInventory = false): int
    {
        $positions = [];

        foreach ($scannedPorts as $position) {
            if (! is_array($position) || count($position) !== 3) {
                continue;
            }

            [$frame, $slot, $port] = array_map('intval', $position);
            $key = implode(':', [$frame, $slot, $port]);
            $positions[$key] = [$frame, $slot, $port];
        }

        if ($positions === []) {
            return 0;
        }

        foreach ($positions as [$frame, $slot, $port]) {
            $this->syncPort($olt->id, $frame, $slot, $port);
        }

        // Only a complete automatic inventory scan may remove coverage for ports
        // that are no longer present. Partial/manual scans never prune other ports.
        if ($replaceInventory) {
            $known = array_fill_keys(array_keys($positions), true);

            $staleIds = OltPortCoverageSnapshot::query()
                ->where('olt_id', $olt->id)
                ->get(['id', 'frame', 'slot', 'port'])
                ->reject(function (OltPortCoverageSnapshot $snapshot) use ($known): bool {
                    $key = implode(':', [
                        (int) $snapshot->frame,
                        (int) $snapshot->slot,
                        (int) $snapshot->port,
                    ]);

                    return isset($known[$key]);
                })
                ->pluck('id');

            if ($staleIds->isNotEmpty()) {
                OltPortCoverageSnapshot::query()->whereIn('id', $staleIds)->delete();
            }
        }

        return count($positions);
    }

    private function syncPort(int $oltId, int $frame, int $slot, int $port): void
    {
        $snapshotQuery = DB::connection('mysql')
            ->table('ont_snapshots')
            ->where('olt_id', $oltId)
            ->where('frame', $frame)
            ->where('slot', $slot)
            ->where('port', $port);

        $totals = (clone $snapshotQuery)
            ->selectRaw("COUNT(*) AS total_ont, COUNT(DISTINCT NULLIF(TRIM(customer_id), '')) AS total_customer")
            ->first();

        $customerIds = (clone $snapshotQuery)
            ->whereNotNull('customer_id')
            ->whereRaw("TRIM(customer_id) <> ''")
            ->distinct()
            ->pluck('customer_id')
            ->map(fn ($id) => trim((string) $id))
            ->filter(fn (string $id) => $id !== '')
            ->unique()
            ->values()
            ->all();

        $regions = collect();
        $regionLookupSucceeded = true;

        if ($customerIds !== []) {
            try {
                foreach (array_chunk($customerIds, 500) as $chunk) {
                    $rows = DB::connection('billing')
                        ->table('tbl_customers as c')
                        ->leftJoin('hris_branch as b', 'b.id', '=', 'c.branch_id')
                        ->leftJoin('tbl_area as a', DB::raw('CAST(c.area_id AS UNSIGNED)'), '=', 'a.id')
                        ->leftJoin('tbl_area_sub as sa', function ($join): void {
                            $join->on(DB::raw('CAST(c.sub_area_id AS UNSIGNED)'), '=', 'sa.id')
                                ->on('sa.area_id', '=', 'a.id');
                        })
                        ->leftJoin('tbl_city as ci', 'ci.id', '=', 'a.id_city')
                        ->leftJoin('tbl_kelurahan as k', DB::raw('CAST(c.kelurahan_id AS UNSIGNED)'), '=', 'k.id')
                        ->whereIn('c.customer_id', $chunk)
                        ->get([
                            'b.branch_name',
                            'ci.city_name',
                            'k.kelurahan_name',
                            'a.area_name',
                            'sa.id as sub_area_id',
                            'sa.sub_area_name',
                        ]);

                    $regions = $regions->concat($rows);
                }
            } catch (\Throwable $exception) {
                // Billing enrichment must never prevent the primary JANETA coverage
                // snapshot from being written. Counts are still useful while the
                // optional geographic joins are being recovered.
                Log::warning('[JANETA] Billing region lookup failed during OLT coverage sync', [
                    'olt_id' => $oltId,
                    'frame' => $frame,
                    'slot' => $slot,
                    'port' => $port,
                    'customer_count' => count($customerIds),
                    'error' => $exception->getMessage(),
                ]);
                $regions = collect();
                $regionLookupSucceeded = false;
            }
        }

        $values = [
            'total_ont' => (int) ($totals->total_ont ?? 0),
            'total_customer' => (int) ($totals->total_customer ?? 0),
            'branches' => $this->uniqueNames($regions->pluck('branch_name')),
            'cities' => $this->uniqueNames($regions->pluck('city_name')),
            'kelurahans' => $this->uniqueNames($regions->pluck('kelurahan_name')),
            'areas' => $this->uniqueNames($regions->pluck('area_name')),
            'sub_areas' => $this->uniqueNames($regions->pluck('sub_area_name')),
            'last_synced_at' => now(),
        ];

        $snapshot = OltPortCoverageSnapshot::query()->updateOrCreate(
            [
                'olt_id' => $oltId,
                'frame' => $frame,
                'slot' => $slot,
                'port' => $port,
            ],
            $values
        );

        // Persist geographic membership by Billing primary key. The legacy CSV
        // remains temporarily for older consumers, but is no longer authoritative.
        $subAreaIds = $regions->pluck('sub_area_id')
            ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($regionLookupSucceeded) {
            DB::table('olt_port_coverage_sub_areas')
                ->where('olt_port_coverage_snapshot_id', $snapshot->id)
                ->delete();
        }

        if ($regionLookupSucceeded && $subAreaIds->isNotEmpty()) {
            DB::table('olt_port_coverage_sub_areas')->insert(
                $subAreaIds->map(fn (int $id) => [
                    'olt_port_coverage_snapshot_id' => $snapshot->id,
                    'billing_sub_area_id' => $id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all()
            );
        }
    }

    /**
     * Return a sorted, comma-separated list of distinct non-empty region names.
     */
    private function uniqueNames($names): ?string
    {
        $unique = $names
            ->map(fn ($name) => trim((string) $name))
            ->filter(fn (string $name) => $name !== '')
            ->unique()
            ->sortBy(fn (string $name) => $name, SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return $unique->isEmpty() ? null : $unique->implode(', ');
    }
}
