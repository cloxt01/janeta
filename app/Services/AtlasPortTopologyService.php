<?php

namespace App\Services;

use App\Models\Olt;
use App\Models\OltPortCoverageSnapshot;
use App\Models\OltPortDescription;
use App\Models\OltPortSnapshot;
use App\Models\OntSnapshot;
use Illuminate\Support\Facades\DB;

/**
 * Builds Atlas port topology exclusively from persisted snapshots and mappings.
 * This service deliberately performs no SSH/network scan.
 */
class AtlasPortTopologyService
{
    public function __construct(
        private readonly PortMonitorSnapshotBuilder $snapshotBuilder
    ) {
    }

    public function build(Olt $olt, int $frame): array
    {
        $snapshots = OltPortSnapshot::query()
            ->where('olt_id', $olt->id)
            ->where('frame', $frame)
            ->orderBy('slot')
            ->orderBy('port')
            ->get();

        // Fill missing port positions from persisted ONT inventory; never scan the OLT here.
        $inventory = OntSnapshot::query()
            ->where('olt_id', $olt->id)
            ->where('frame', $frame)
            ->get(['slot', 'port', 'run_state', 'last_down_cause']);

        $existing = $snapshots
            ->filter(fn ($row) => (int) $row->total_ont > 0)
            ->mapWithKeys(fn ($row) => [$row->slot.':'.$row->port => true]);

        foreach ($inventory->groupBy(fn ($row) => $row->slot.':'.$row->port) as $key => $rows) {
            if ($existing->has($key)) {
                continue;
            }

            $first = $rows->first();
            $online = $rows->filter(fn ($row) => strtolower((string) $row->run_state) === 'online')->count();
            $los = $rows->filter(fn ($row) => strtolower((string) $row->run_state) !== 'online'
                && str_contains(strtolower((string) $row->last_down_cause), 'los'))->count();

            $snapshots = $snapshots->reject(fn ($row) => $row->slot.':'.$row->port === $key)->values();
            $snapshots->push(new OltPortSnapshot([
                'olt_id' => $olt->id,
                'frame' => $frame,
                'slot' => $first->slot,
                'port' => $first->port,
                'total_ont' => $rows->count(),
                'online' => $online,
                'offline' => $rows->count() - $online,
                'los' => $los,
                'dying_gasp' => $rows->filter(fn ($row) => str_contains(strtolower((string) $row->last_down_cause), 'dying'))->count(),
            ]));
        }

        if ($snapshots->isEmpty()) {
            return [null, 'Belum ada snapshot port maupun ONT untuk OLT dan frame ini.'];
        }

        $scan = $this->snapshotBuilder->build($olt->name, $frame, $snapshots);
        $scan['olt_id'] = (int) $olt->id;
        $scan['frame'] = $frame;
        $scan['scanned_at'] = $snapshots->max('scanned_at');

        $positions = collect($scan['slots'])->flatMap(fn (array $slotScan) =>
            collect($slotScan['ports'])->map(fn (array $port) => [
                'olt_id' => $olt->id,
                'frame' => $frame,
                'slot' => $slotScan['slot'],
                'port' => $port['port'],
            ])
        );

        $descriptions = OltPortDescription::forPositions($positions);
        foreach ($scan['slots'] as &$slotScan) {
            foreach ($slotScan['ports'] as &$port) {
                $port['description'] = $descriptions->get(OltPortDescription::positionKey(
                    $olt->id,
                    $frame,
                    $slotScan['slot'],
                    $port['port']
                ));
            }
            unset($port);
        }
        unset($slotScan);

        $scan = $this->attachPortCoverage($scan, (int) $olt->id, $frame);
        $scan = $this->attachPortRkLocations($scan, (int) $olt->id, $frame);
        $scan = $this->attachPortOntDetails($scan, (int) $olt->id, $frame);

        return [$scan, null];
    }

    protected function attachPortCoverage(array $scan, int $oltId, int $frame): array
    {
        $coverage = OltPortCoverageSnapshot::query()
            ->where('olt_id', $oltId)
            ->where('frame', $frame)
            ->get()
            ->keyBy(fn (OltPortCoverageSnapshot $item): string => $item->slot.':'.$item->port);

        $subAreaLinks = DB::table('olt_port_coverage_sub_areas as link')
            ->join('olt_port_coverage_snapshots as snapshot', 'snapshot.id', '=', 'link.olt_port_coverage_snapshot_id')
            ->where('snapshot.olt_id', $oltId)
            ->where('snapshot.frame', $frame)
            ->get(['snapshot.slot', 'snapshot.port', 'link.billing_sub_area_id'])
            ->groupBy(fn ($row) => $row->slot.':'.$row->port);

        $subAreaIds = $subAreaLinks->flatten(1)->pluck('billing_sub_area_id')->unique()->values();
        $billingSubAreas = $subAreaIds->isEmpty()
            ? collect()
            : DB::connection('billing')->table('tbl_area_sub as sa')
                ->leftJoin('tbl_area as a', 'a.id', '=', 'sa.area_id')
                ->whereIn('sa.id', $subAreaIds)
                ->get(['sa.id', 'sa.sub_area_name', 'sa.area_id', 'a.area_name'])
                ->keyBy(fn ($subArea) => (int) $subArea->id);

        foreach ($scan['slots'] as &$slotScan) {
            foreach ($slotScan['ports'] as &$port) {
                $key = $slotScan['slot'].':'.$port['port'];
                $item = $coverage->get($key);
                $port['coverage'] = [
                    'totalCustomer' => (int) ($item?->total_customer ?? 0),
                    'branches' => $item?->branches,
                    'cities' => $item?->cities,
                    'kelurahans' => $item?->kelurahans,
                    'areas' => $item?->areas,
                    'subAreas' => $item?->sub_areas,
                    'subAreaItems' => ($subAreaLinks->get($key, collect()))
                        ->map(fn ($link) => $billingSubAreas->get($link->billing_sub_area_id))
                        ->filter()
                        ->map(fn ($subArea) => [
                            'id' => (int) $subArea->id,
                            'name' => $subArea->sub_area_name,
                            'areaId' => (int) $subArea->area_id,
                            'areaName' => $subArea->area_name,
                        ])->values()->all(),
                ];
            }
            unset($port);
        }
        unset($slotScan);

        return $scan;
    }

    protected function attachPortRkLocations(array $scan, int $oltId, int $frame): array
    {
        try {
            $portRks = DB::table('olt_port_descriptions')
                ->where('olt_id', $oltId)
                ->where('frame', $frame)
                ->whereNotNull('rk_id')
                ->get(['slot', 'port', 'rk_id'])
                ->keyBy(fn ($item): string => $item->slot.':'.$item->port);

            $rkIds = $portRks->pluck('rk_id')->filter()->unique()->values();
            $rks = $rkIds->isEmpty()
                ? collect()
                : DB::connection('billing')->table('tbl_rk')
                    ->whereIn('id', $rkIds)
                    ->get([
                        'id',
                        'rk_name',
                        'lon',
                        'lat',
                        'lokasi',
                    ])
                    ->map(function ($rk) {
                        // radius.tbl_rk stores coordinates as lon/lat.
                        $rk->longitude = $rk->lon;
                        $rk->latitude = $rk->lat;

                        return $rk;
                    })
                    ->keyBy('id');

            foreach ($scan['slots'] as &$slotScan) {
                foreach ($slotScan['ports'] as &$port) {
                    $mapping = $portRks->get($slotScan['slot'].':'.$port['port']);
                    $rk = $mapping ? $rks->get($mapping->rk_id) : null;

                    $port['rk_id'] = $mapping ? (int) $mapping->rk_id : null;
                    $port['rk'] = $rk ? [
                        'id' => (int) $rk->id,
                        'name' => $rk->rk_name,
                        'location' => $rk->lokasi,
                        'longitude' => (float) $rk->longitude,
                        'latitude' => (float) $rk->latitude,
                    ] : null;
                }
                unset($port);
            }
            unset($slotScan);
        } catch (\Throwable $exception) {
            report($exception);
            foreach ($scan['slots'] as &$slotScan) {
                foreach ($slotScan['ports'] as &$port) {
                    $port['rk_id'] = null;
                    $port['rk'] = null;
                }
                unset($port);
            }
            unset($slotScan);
        }

        return $scan;
    }

    protected function attachPortOntDetails(array $scan, int $oltId, int $frame): array
    {
        $onts = OntSnapshot::query()
            ->where('olt_id', $oltId)
            ->where('frame', $frame)
            ->get(['slot', 'port', 'ont_id', 'serial_number', 'customer_id', 'run_state', 'last_down_time', 'last_down_cause']);

        $customerIds = $onts->pluck('customer_id')->filter()->unique()->values();
        $customers = collect();

        if ($customerIds->isNotEmpty()) {
            try {
                $customers = DB::connection('billing')
                    ->table('tbl_customers as c')
                    ->leftJoin('tbl_area_sub as sa', function ($join): void {
                        $join->on(DB::raw('CAST(c.sub_area_id AS UNSIGNED)'), '=', 'sa.id');
                    })
                    ->whereIn('c.customer_id', $customerIds)
                    ->get([
                        'c.customer_id',
                        'c.fullname',
                        'sa.id as billing_sub_area_id',
                        'sa.sub_area_name as billing_sub_area_name',
                    ])
                    ->keyBy(fn ($customer) => (string) $customer->customer_id);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $ontsByPort = $onts->groupBy(fn ($ont) => $ont->slot.':'.$ont->port);
        foreach ($scan['slots'] as &$slotScan) {
            foreach ($slotScan['ports'] as &$port) {
                $portOnts = $ontsByPort->get($slotScan['slot'].':'.$port['port'], collect());
                $port['onts'] = $portOnts->map(function ($ont) use ($customers): array {
                    $customer = $customers->get((string) $ont->customer_id);

                    return [
                        'ontId' => $ont->ont_id,
                        'serialNumber' => $ont->serial_number,
                        'customerId' => $ont->customer_id,
                        'customerName' => $customer?->fullname,
                        'billingSubAreaId' => $customer?->billing_sub_area_id ? (int) $customer->billing_sub_area_id : null,
                        'billingSubAreaName' => $customer?->billing_sub_area_name,
                        'status' => strtolower((string) $ont->run_state) === 'online' ? 'online' : 'offline',
                        'lastDownTime' => $ont->last_down_time,
                        'lastDownCause' => $ont->last_down_cause,
                    ];
                })->values()->all();
            }
            unset($port);
        }
        unset($slotScan);

        return $scan;
    }
}
