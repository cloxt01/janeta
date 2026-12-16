<?php

namespace App\Services;

use App\Models\Incident;
use App\Models\Olt;
use App\Models\OntSnapshot;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class IncidentRecorder
{
    /**
     * Buka/perbarui/tutup incident berdasarkan ONT yang sedang down per port.
     *
     * Method ini tidak menyaring penyebab down; pemanggil yang menentukan ONT mana
     * yang masuk $groups (saat ini janeta:alarms hanya mengirim ONT LOS).
     *
     * @param  array<string, array{olt:string, frame:mixed, slot:mixed, port:mixed, onts:array}>  $groups
     * @param  array<int, array{olt_id:int, frame:int, slot:int, port:int}>|null  $portScope  Port yang berhasil dipindai; null = semua incident aktif.
     * @return array<int, array<string, mixed>> Incident yang baru ditutup.
     */
    public function syncMassOffline(array $groups, int $threshold, ?array $portScope = null): array
    {
        if ($portScope === []) {
            return [];
        }

        $oltIds = Olt::query()
            ->whereIn('name', collect($groups)->pluck('olt')->unique())
            ->pluck('id', 'name');
        $ports = [];

        foreach ($groups as $group) {
            $oltId = $oltIds->get($group['olt']);
            if ($oltId === null) {
                Log::warning('Incident dilewati karena OLT tidak ditemukan.', [
                    'olt' => $group['olt'],
                ]);

                continue;
            }

            $key = $this->portKey($oltId, $group['frame'], $group['slot'], $group['port']);
            $ports[$key] = [
                'olt_id' => $oltId,
                'frame' => $group['frame'],
                'slot' => $group['slot'],
                'port' => $group['port'],
                'onts' => collect($group['onts'] ?? [])->values()->all(),
            ];
        }

        $alarmPositions = collect($ports)->flatMap(
            fn (array $group) => collect($group['onts'])->map(
                fn (array $ont) => [
                    'olt_id' => $group['olt_id'],
                    'frame' => $group['frame'],
                    'slot' => $group['slot'],
                    'port' => $group['port'],
                    'ont_id' => $ont['ontId'],
                ]
            )
        );
        $alarmSnapshots = $this->snapshotsByPosition($alarmPositions);
        $billingCustomers = $this->billingCustomersById(
            $alarmSnapshots->pluck('customer_id')->filter()->unique()->values()->all()
        );

        return DB::transaction(function () use ($ports, $alarmSnapshots, $billingCustomers, $threshold, $portScope): array {
            $activeIncidents = Incident::query()
                ->whereNull('resolved_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Incident $incident) => $this->portKey(
                    $incident->olt_id,
                    $incident->frame,
                    $incident->slot,
                    $incident->port
                ));

            if ($portScope !== null) {
                $scopedPortKeys = collect($portScope)
                    ->map(fn (array $position) => $this->portKey(
                        $position['olt_id'],
                        $position['frame'],
                        $position['slot'],
                        $position['port']
                    ))
                    ->flip();
                $activeIncidents = $activeIncidents
                    ->filter(fn (Incident $incident, string $key) => $scopedPortKeys->has($key));
            }

            $now = now();

            foreach ($ports as $key => $group) {
                $incident = $activeIncidents->get($key);
                if (! $incident && count($group['onts']) < max(1, $threshold)) {
                    continue;
                }

                if (! $incident) {
                    $incident = Incident::query()->create([
                        'olt_id' => $group['olt_id'],
                        'frame' => $group['frame'],
                        'slot' => $group['slot'],
                        'port' => $group['port'],
                        'threshold' => max(1, $threshold),
                        'started_at' => $now,
                    ]);
                    $activeIncidents->put($key, $incident);
                }

                $this->syncIncidentCustomers($incident, $group, $alarmSnapshots, $billingCustomers, $now);
            }

            $activeIds = $activeIncidents->pluck('id');
            if ($activeIds->isEmpty()) {
                return [];
            }

            $unresolvedCustomers = DB::table('incident_customers')
                ->whereIn('incident_id', $activeIds)
                ->whereNull('up_at')
                ->get();
            $liveSnapshots = $this->snapshotsByPosition($unresolvedCustomers);
            $currentlyDown = $this->currentlyDownPositions($ports);

            foreach ($unresolvedCustomers as $customer) {
                $key = $this->customerKey($customer);
                if (isset($currentlyDown[$key])) {
                    continue;
                }

                $snapshot = $liveSnapshots->get($key);
                if (! $snapshot
                    || strtolower((string) $snapshot->run_state) !== 'online'
                    || ! $snapshot->last_scraped_at) {
                    continue;
                }

                $lastScrapedAt = Carbon::parse($snapshot->last_scraped_at);
                if ($lastScrapedAt->lt(Carbon::parse($customer->down_at))) {
                    continue;
                }

                DB::table('incident_customers')
                    ->where('incident_id', $customer->incident_id)
                    ->where('olt_id', $customer->olt_id)
                    ->where('frame', $customer->frame)
                    ->where('slot', $customer->slot)
                    ->where('port', $customer->port)
                    ->where('ont_id', $customer->ont_id)
                    ->update(['up_at' => $lastScrapedAt]);
            }

            $stillDownCounts = DB::table('incident_customers')
                ->whereIn('incident_id', $activeIds)
                ->whereNull('up_at')
                ->select('incident_id', DB::raw('COUNT(*) as down_count'))
                ->groupBy('incident_id')
                ->pluck('down_count', 'incident_id');

            $resolvedIncidents = [];
            foreach ($activeIncidents as $incident) {
                $downCount = (int) ($stillDownCounts->get($incident->id) ?? 0);
                $incidentThreshold = max(1, (int) $incident->threshold);
                if ($downCount >= $incidentThreshold) {
                    continue;
                }

                $incident->update(['resolved_at' => $now]);
                $resolvedIncidents[] = [
                    'id' => $incident->id,
                    'olt_id' => $incident->olt_id,
                    'frame' => $incident->frame,
                    'slot' => $incident->slot,
                    'port' => $incident->port,
                    'started_at' => $incident->started_at->toDateTimeString(),
                    'resolved_at' => $now->toDateTimeString(),
                    'affected_onts' => DB::table('incident_customers')
                        ->where('incident_id', $incident->id)
                        ->count(),
                    'down_onts' => $downCount,
                    'threshold' => $incidentThreshold,
                ];
            }

            return $resolvedIncidents;
        });
    }

    private function syncIncidentCustomers(
        Incident $incident,
        array $group,
        Collection $alarmSnapshots,
        Collection $billingCustomers,
        mixed $now
    ): void {
        $existing = DB::table('incident_customers')
            ->where('incident_id', $incident->id)
            ->get()
            ->keyBy(fn (object $customer) => $this->customerKey($customer));

        foreach ($group['onts'] as $ont) {
            $ontId = (int) $ont['ontId'];
            $position = [
                'olt_id' => $group['olt_id'],
                'frame' => $group['frame'],
                'slot' => $group['slot'],
                'port' => $group['port'],
                'ont_id' => $ontId,
            ];
            $key = $this->customerKey($position);
            $customerId = $alarmSnapshots->get($key)?->customer_id;
            $billing = $customerId ? $billingCustomers->get((string) $customerId) : null;
            $customer = $existing->get($key);

            if (! $customer) {
                DB::table('incident_customers')->insert([
                    'incident_id' => $incident->id,
                    ...$position,
                    'customer_id' => $customerId,
                    ...$this->billingSnapshotAttributes($billing),
                    'down_at' => $now,
                ]);

                continue;
            }

            $changes = [];
            if ($customer->up_at !== null) {
                $changes = [
                    'down_at' => $now,
                    'up_at' => null,
                    'up_email_sent_at' => null,
                ];
            }
            if ($customerId !== null && $customer->customer_id !== $customerId) {
                $changes['customer_id'] = $customerId;
            }
            if ($billing !== null) {
                $changes = array_merge($changes, $this->billingSnapshotAttributes($billing));
            }

            if ($changes !== []) {
                DB::table('incident_customers')
                    ->where('incident_id', $incident->id)
                    ->where('olt_id', $position['olt_id'])
                    ->where('frame', $position['frame'])
                    ->where('slot', $position['slot'])
                    ->where('port', $position['port'])
                    ->where('ont_id', $position['ont_id'])
                    ->update($changes);
            }
        }
    }

    /**
     * Resolve customer and area metadata from the read-only Billing database.
     * Snapshot tables remain exclusively on the primary JANETA connection.
     */
    private function billingCustomersById(array $customerIds): Collection
    {
        $customerIds = collect($customerIds)
            ->filter(fn ($id) => is_scalar($id) && trim((string) $id) !== '')
            ->map(fn ($id) => trim((string) $id))
            ->unique()
            ->values();

        if ($customerIds->isEmpty() || ! config('database.connections.billing.host')) {
            return collect();
        }

        try {
            return DB::connection('billing')
                ->table('tbl_customers as c')
                ->leftJoin('tbl_area as a', DB::raw('CAST(c.area_id AS UNSIGNED)'), '=', 'a.id')
                ->leftJoin('tbl_area_sub as s', function ($join): void {
                    $join->on(DB::raw('CAST(c.sub_area_id AS UNSIGNED)'), '=', 's.id')
                        ->on('s.area_id', '=', 'a.id');
                })
                ->whereIn('c.customer_id', $customerIds->all())
                ->get([
                    'c.customer_id',
                    'c.fullname',
                    'c.branch_id',
                    'c.area_id',
                    'c.sub_area_id',
                    'a.area_name as billing_area_name',
                    's.sub_area_name as billing_sub_area_name',
                ])
                ->keyBy(fn (object $row): string => (string) $row->customer_id);
        } catch (\Throwable $exception) {
            Log::warning('Incident: metadata pelanggan Billing tidak dapat dimuat; pencatatan incident tetap dilanjutkan.', [
                'customer_count' => $customerIds->count(),
                'message' => $exception->getMessage(),
            ]);

            return collect();
        }
    }

    private function billingSnapshotAttributes(?object $billing): array
    {
        if ($billing === null) {
            return [];
        }

        $areaId = (int) ($billing->area_id ?? 0);
        $subAreaId = (int) ($billing->sub_area_id ?? 0);

        return [
            'billing_fullname' => $billing->fullname ?: null,
            'billing_branch_id' => filled($billing->branch_id) ? (string) $billing->branch_id : null,
            'billing_area_id' => $areaId > 0 ? $areaId : null,
            'billing_area_name' => $billing->billing_area_name ?: null,
            'billing_sub_area_id' => $subAreaId > 0 ? $subAreaId : null,
            'billing_sub_area_name' => $billing->billing_sub_area_name ?: null,
        ];
    }

    private function snapshotsByPosition(iterable $positions): Collection
    {
        $positions = collect($positions);
        $oltIds = $positions->pluck('olt_id')->filter()->unique()->values();
        $frames = $positions->pluck('frame')->filter(fn ($value) => $value !== null && $value !== '')->unique()->values();
        $slots = $positions->pluck('slot')->filter(fn ($value) => $value !== null && $value !== '')->unique()->values();
        $ports = $positions->pluck('port')->filter(fn ($value) => $value !== null && $value !== '')->unique()->values();
        $ontIds = $positions->pluck('ont_id')->filter(fn ($value) => $value !== null && $value !== '')->unique()->values();

        if ($oltIds->isEmpty() || $frames->isEmpty() || $slots->isEmpty() || $ports->isEmpty() || $ontIds->isEmpty()) {
            return collect();
        }

        return OntSnapshot::query()
            ->whereIn('olt_id', $oltIds)
            ->whereIn('frame', $frames)
            ->whereIn('slot', $slots)
            ->whereIn('port', $ports)
            ->whereIn('ont_id', $ontIds)
            ->get(['olt_id', 'frame', 'slot', 'port', 'ont_id', 'customer_id', 'run_state', 'last_scraped_at'])
            ->keyBy(fn (OntSnapshot $snapshot) => $this->customerKey($snapshot));
    }

    private function currentlyDownPositions(array $groups): array
    {
        $positions = [];
        foreach ($groups as $group) {
            foreach ($group['onts'] as $ont) {
                $positions[$this->customerKey([
                    'olt_id' => $group['olt_id'],
                    'frame' => $group['frame'],
                    'slot' => $group['slot'],
                    'port' => $group['port'],
                    'ont_id' => $ont['ontId'],
                ])] = true;
            }
        }

        return $positions;
    }

    private function portKey(mixed $oltId, mixed $frame, mixed $slot, mixed $port): string
    {
        return implode(':', [$oltId, $frame, $slot, $port]);
    }

    private function customerKey(object|array $position): string
    {
        return implode(':', [
            data_get($position, 'olt_id'),
            data_get($position, 'frame'),
            data_get($position, 'slot'),
            data_get($position, 'port'),
            data_get($position, 'ont_id'),
        ]);
    }
}
