<?php

namespace App\Services;

use App\Events\IncidentUpdated;
use App\Models\Incident;
use App\Models\IncidentPort;
use App\Models\Olt;
use App\Models\OntSnapshot;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class IncidentRecorder
{
    /**
     * Keep the LOS threshold per physical GPON port, while correlating qualifying
     * ports on the same OLT into one parent incident.
     *
     * A supplied portScope contains only successfully scanned ports. Ports outside
     * that scope are never treated as recovered.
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
                Log::warning('Incident skipped because OLT was not found.', ['olt' => $group['olt']]);
                continue;
            }

            $key = $this->portKey($oltId, $group['frame'], $group['slot'], $group['port']);
            $ports[$key] = [
                'olt_id' => $oltId,
                'frame' => (int) $group['frame'],
                'slot' => (int) $group['slot'],
                'port' => (int) $group['port'],
                'onts' => collect($group['onts'] ?? [])->values()->all(),
            ];
        }

        $alarmPositions = collect($ports)->flatMap(fn (array $group) => collect($group['onts'])->map(
            fn (array $ont) => [
                'olt_id' => $group['olt_id'], 'frame' => $group['frame'],
                'slot' => $group['slot'], 'port' => $group['port'],
                'ont_id' => $ont['ontId'],
            ]
        ));
        $alarmSnapshots = $this->snapshotsByPosition($alarmPositions);
        $billingCustomers = $this->billingCustomersById(
            $alarmSnapshots->pluck('customer_id')->filter()->unique()->values()->all()
        );

        return DB::transaction(function () use ($ports, $alarmSnapshots, $billingCustomers, $threshold, $portScope): array {
            $now = now();
            $scopeKeys = $portScope === null ? null : collect($portScope)->map(
                fn (array $position) => $this->portKey(
                    $position['olt_id'], $position['frame'], $position['slot'], $position['port']
                )
            )->flip();

            $activePorts = IncidentPort::query()
                ->whereNull('resolved_at')
                ->with('incident')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->filter(fn (IncidentPort $port) => $scopeKeys === null || $scopeKeys->has(
                    $this->portKey($port->olt_id, $port->frame, $port->slot, $port->port)
                ));

            $activeByPosition = $activePorts->keyBy(fn (IncidentPort $port) => $this->portKey(
                $port->olt_id, $port->frame, $port->slot, $port->port
            ));

            foreach ($ports as $key => $group) {
                $portIncident = $activeByPosition->get($key);

                if (! $portIncident && count($group['onts']) < max(1, $threshold)) {
                    continue;
                }

                if (! $portIncident) {
                    $parent = Incident::query()
                        ->whereNull('resolved_at')
                        ->where('event_type', 'LOS')
                        ->whereHas('ports', fn ($query) => $query
                            ->where('incident_ports.olt_id', $group['olt_id']))
                        ->where('started_at', '>=', $now->copy()->subMinutes(max(1, (int) config('janeta.alarm_correlation_minutes', 5))))
                        ->whereDoesntHave('ports', fn ($query) => $query
                            ->where('olt_id', $group['olt_id'])
                            ->where('frame', $group['frame'])
                            ->where('slot', $group['slot'])
                            ->where('port', $group['port']))
                        ->orderBy('started_at')
                        ->lockForUpdate()
                        ->first();

                    if (! $parent) {
                        $parent = Incident::query()->create([
                            'title' => 'Gangguan mass LOS - ' . (Olt::query()->whereKey($group['olt_id'])->value('name') ?? 'OLT'),
                            'event_type' => 'LOS',
                            'started_at' => $now,
                        ]);
                    }

                    $portIncident = IncidentPort::query()->create([
                        'incident_id' => $parent->id,
                        'olt_id' => $group['olt_id'],
                        'frame' => $group['frame'],
                        'slot' => $group['slot'],
                        'port' => $group['port'],
                        'threshold' => max(1, $threshold),
                        'started_at' => $now,
                    ]);
                    $activePorts->push($portIncident->load('incident'));
                    $activeByPosition->put($key, $portIncident);
                }

                $this->syncIncidentCustomers(
                    $portIncident->incident,
                    $group,
                    $alarmSnapshots,
                    $billingCustomers,
                    $now
                );
            }

            if ($activePorts->isEmpty()) {
                return [];
            }

            $incidentIds = $activePorts->pluck('incident_id')->unique()->values();
            $scannedPortKeys = $activePorts->map(fn (IncidentPort $port) => $this->portKey(
                $port->olt_id, $port->frame, $port->slot, $port->port
            ))->flip();
            $unresolvedCustomers = DB::table('incident_customers')
                ->whereIn('incident_id', $incidentIds)
                ->whereNull('up_at')
                ->get()
                ->filter(fn (object $customer) => $scannedPortKeys->has($this->portKey(
                    $customer->olt_id, $customer->frame, $customer->slot, $customer->port
                )));
            $liveSnapshots = $this->snapshotsByPosition($unresolvedCustomers);
            $currentlyDown = $this->currentlyDownPositions($ports);

            foreach ($unresolvedCustomers as $customer) {
                if (isset($currentlyDown[$this->customerKey($customer)])) {
                    continue;
                }

                $snapshot = $liveSnapshots->get($this->customerKey($customer));
                if (! $snapshot || strtolower((string) $snapshot->run_state) !== 'online' || ! $snapshot->last_scraped_at) {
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

            $resolved = [];
            foreach ($activePorts as $portIncident) {
                $portKey = $this->portKey($portIncident->olt_id, $portIncident->frame, $portIncident->slot, $portIncident->port);
                $downCount = DB::table('incident_customers')
                    ->where('incident_id', $portIncident->incident_id)
                    ->where('olt_id', $portIncident->olt_id)
                    ->where('frame', $portIncident->frame)
                    ->where('slot', $portIncident->slot)
                    ->where('port', $portIncident->port)
                    ->whereNull('up_at')
                    ->count();

                if ($downCount >= max(1, (int) $portIncident->threshold)) {
                    continue;
                }

                $portIncident->update(['resolved_at' => $now]);
                $resolved[] = [
                    'incident_id' => $portIncident->incident_id,
                    'olt_id' => $portIncident->olt_id,
                    'frame' => $portIncident->frame,
                    'slot' => $portIncident->slot,
                    'port' => $portIncident->port,
                    'affected_onts' => DB::table('incident_customers')
                        ->where('incident_id', $portIncident->incident_id)
                        ->where('olt_id', $portIncident->olt_id)
                        ->where('frame', $portIncident->frame)
                        ->where('slot', $portIncident->slot)
                        ->where('port', $portIncident->port)
                        ->count(),
                    'down_onts' => $downCount,
                    'threshold' => (int) $portIncident->threshold,
                ];
            }

            $resolvedParents = [];
            foreach ($incidentIds as $incidentId) {
                $hasActivePorts = IncidentPort::query()
                    ->where('incident_id', $incidentId)
                    ->whereNull('resolved_at')
                    ->exists();

                if ($hasActivePorts) {
                    continue;
                }

                $parent = Incident::query()->whereKey($incidentId)->whereNull('resolved_at')->first();
                if (! $parent) {
                    continue;
                }

                $parent->update(['resolved_at' => $now]);
                $portResults = collect($resolved)->where('incident_id', $incidentId);
                $resolvedParents[] = [
                    'id' => $parent->id,
                    'started_at' => $parent->started_at->toDateTimeString(),
                    'resolved_at' => $now->toDateTimeString(),
                    'ports' => $portResults->values()->all(),
                    'affected_onts' => DB::table('incident_customers')->where('incident_id', $incidentId)->count(),
                    'down_onts' => DB::table('incident_customers')->where('incident_id', $incidentId)->whereNull('up_at')->count(),
                ];
            }

            foreach ($incidentIds as $incidentId) {
                $parent = Incident::query()->find($incidentId);
                if ($parent) {
                    IncidentUpdated::dispatch($parent->realtimePayload($parent->resolved_at ? 'recovered' : 'ports_updated'));
                }
            }

            return $resolvedParents;
        });
    }

    private function syncIncidentCustomers(Incident $incident, array $group, Collection $alarmSnapshots, Collection $billingCustomers, mixed $now): void
    {
        $existing = DB::table('incident_customers')
            ->where('incident_id', $incident->id)
            ->where('olt_id', $group['olt_id'])
            ->where('frame', $group['frame'])
            ->where('slot', $group['slot'])
            ->where('port', $group['port'])
            ->get()
            ->keyBy(fn (object $customer) => $this->customerKey($customer));

        foreach ($group['onts'] as $ont) {
            $ontId = (int) $ont['ontId'];
            $position = [
                'olt_id' => $group['olt_id'], 'frame' => $group['frame'],
                'slot' => $group['slot'], 'port' => $group['port'], 'ont_id' => $ontId,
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
                $changes = ['down_at' => $now, 'up_at' => null, 'up_email_sent_at' => null];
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

    private function billingCustomersById(array $customerIds): Collection
    {
        $customerIds = collect($customerIds)->filter(fn ($id) => is_scalar($id) && trim((string) $id) !== '')
            ->map(fn ($id) => trim((string) $id))->unique()->values();

        if ($customerIds->isEmpty() || ! config('database.connections.billing.host')) {
            return collect();
        }

        try {
            return DB::connection('billing')->table('tbl_customers as c')
                ->leftJoin('tbl_area as a', DB::raw('CAST(c.area_id AS UNSIGNED)'), '=', 'a.id')
                ->leftJoin('tbl_area_sub as s', function ($join): void {
                    $join->on(DB::raw('CAST(c.sub_area_id AS UNSIGNED)'), '=', 's.id')->on('s.area_id', '=', 'a.id');
                })
                ->whereIn('c.customer_id', $customerIds->all())
                ->get([
                    'c.customer_id', 'c.fullname', 'c.branch_id', 'c.area_id', 'c.sub_area_id',
                    'a.area_name as billing_area_name', 's.sub_area_name as billing_sub_area_name',
                ])->keyBy(fn (object $row): string => (string) $row->customer_id);
        } catch (\Throwable $exception) {
            Log::warning('Incident: billing metadata unavailable; incident recording continues.', [
                'customer_count' => $customerIds->count(), 'message' => $exception->getMessage(),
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
        $frames = $positions->pluck('frame')->filter(fn ($v) => $v !== null && $v !== '')->unique()->values();
        $slots = $positions->pluck('slot')->filter(fn ($v) => $v !== null && $v !== '')->unique()->values();
        $ports = $positions->pluck('port')->filter(fn ($v) => $v !== null && $v !== '')->unique()->values();
        $ontIds = $positions->pluck('ont_id')->filter(fn ($v) => $v !== null && $v !== '')->unique()->values();

        if ($oltIds->isEmpty() || $frames->isEmpty() || $slots->isEmpty() || $ports->isEmpty() || $ontIds->isEmpty()) {
            return collect();
        }

        return OntSnapshot::query()->whereIn('olt_id', $oltIds)->whereIn('frame', $frames)
            ->whereIn('slot', $slots)->whereIn('port', $ports)->whereIn('ont_id', $ontIds)
            ->get(['olt_id', 'frame', 'slot', 'port', 'ont_id', 'customer_id', 'run_state', 'last_scraped_at'])
            ->keyBy(fn (OntSnapshot $snapshot) => $this->customerKey($snapshot));
    }

    private function currentlyDownPositions(array $groups): array
    {
        $positions = [];
        foreach ($groups as $group) {
            foreach ($group['onts'] as $ont) {
                $positions[$this->customerKey([
                    'olt_id' => $group['olt_id'], 'frame' => $group['frame'],
                    'slot' => $group['slot'], 'port' => $group['port'], 'ont_id' => $ont['ontId'],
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
            data_get($position, 'olt_id'), data_get($position, 'frame'),
            data_get($position, 'slot'), data_get($position, 'port'), data_get($position, 'ont_id'),
        ]);
    }
}
