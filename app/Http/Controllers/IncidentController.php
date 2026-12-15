<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\Olt;
use App\Models\OltPortDescription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class IncidentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:active,resolved,all'],
            'q' => ['nullable', 'string', 'max:100'],
            'period' => ['nullable', 'integer', 'in:30,60,180,360,720,1440,4320,10080,43200,259200,525600'],
        ]);

        $status = $filters['status'] ?? 'active';
        $search = trim($filters['q'] ?? '');
        $period = (int) ($filters['period'] ?? 4320);
        $periodLabel = match ($period) {
            30 => '30 menit',
            60 => '1 jam',
            180 => '3 jam',
            360 => '6 jam',
            720 => '12 jam',
            1440 => '24 jam',
            4320 => '3 hari',
            10080 => '7 hari',
            43200 => '30 hari',
            259200 => '6 bulan',
            525600 => '1 tahun',
            default => '3 hari',
        };

        $query = Incident::query()
            ->leftJoin('olts', 'incidents.olt_id', '=', 'olts.id')
            ->select('incidents.*', 'olts.name as olt_name')
            ->addSelect([
                'affected_count' => DB::table('incident_customers')
                    ->selectRaw('count(*)')
                    ->whereColumn('incident_customers.incident_id', 'incidents.id'),
            ]);

        if ($status === 'active') {
            $query->whereNull('incidents.resolved_at');
        } elseif ($status === 'resolved') {
            $query->whereNotNull('incidents.resolved_at');
        }

        if ($search !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $query->where('olts.name', 'like', "%{$search}%")
                    ->orWhereExists(function ($customers) use ($search): void {
                        $customers->selectRaw('1')
                            ->from('incident_customers')
                            ->whereColumn('incident_customers.incident_id', 'incidents.id')
                            ->where('incident_customers.customer_id', 'like', "%{$search}%");
                    });

                if (ctype_digit($search)) {
                    $query->orWhere('incidents.id', (int) $search);
                }

                if (preg_match('/^(\d+)\/(\d+)\/(\d+)$/', $search, $position) === 1) {
                    $query->orWhere(function (Builder $portQuery) use ($position): void {
                        $portQuery->where('incidents.frame', (int) $position[1])
                            ->where('incidents.slot', (int) $position[2])
                            ->where('incidents.port', (int) $position[3]);
                    });
                }
            });
        }

        if ($status === 'all') {
            $query->orderByRaw('CASE WHEN incidents.resolved_at IS NULL THEN 0 ELSE 1 END');
        }

        $incidents = $query
            ->orderByDesc('incidents.started_at')
            ->paginate(20)
            ->withQueryString();

        $descriptions = OltPortDescription::forPositions(
            $incidents->getCollection()->map(fn (Incident $incident): array => [
                'olt_id' => $incident->olt_id,
                'frame' => $incident->frame,
                'slot' => $incident->slot,
                'port' => $incident->port,
            ])
        );

        $incidents->getCollection()->transform(function (Incident $incident) use ($descriptions): Incident {
            $positionKey = OltPortDescription::positionKey(
                $incident->olt_id,
                $incident->frame,
                $incident->slot,
                $incident->port
            );
            $incident->setAttribute('port_description', $descriptions->get($positionKey));
            $incident->setAttribute(
                'duration_label',
                $incident->started_at?->diffForHumans($incident->resolved_at ?? now(), true) ?? '—'
            );

            return $incident;
        });

        $timelineEnd = now();
        $timelineStart = $timelineEnd->copy()->subMinutes($period);
        $timelineWindowSeconds = max(1, $timelineEnd->getTimestamp() - $timelineStart->getTimestamp());

        $timelineIncidents = Incident::query()
            ->leftJoin('olts', 'incidents.olt_id', '=', 'olts.id')
            ->where('incidents.started_at', '<=', $timelineEnd)
            ->where(function (Builder $query) use ($timelineStart): void {
                $query->whereNull('incidents.resolved_at')
                    ->orWhere('incidents.resolved_at', '>=', $timelineStart);
            })
            ->orderBy('incidents.started_at')
            ->get([
                'incidents.id', 'incidents.olt_id', 'incidents.frame',
                'incidents.slot', 'incidents.port', 'incidents.started_at',
                'incidents.resolved_at', 'olts.name as olt_name',
            ])
            ->map(function (Incident $incident) use ($timelineStart, $timelineEnd, $timelineWindowSeconds): Incident {
                $startAt = $incident->started_at && $incident->started_at->gt($timelineStart)
                    ? $incident->started_at
                    : $timelineStart;
                $endAt = $incident->resolved_at && $incident->resolved_at->lt($timelineEnd)
                    ? $incident->resolved_at
                    : $timelineEnd;

                $left = (($startAt->getTimestamp() - $timelineStart->getTimestamp()) / $timelineWindowSeconds) * 100;
                $width = (($endAt->getTimestamp() - $startAt->getTimestamp()) / $timelineWindowSeconds) * 100;

                $incident->setAttribute('timeline_left', max(0, min(100, $left)));
                $incident->setAttribute('timeline_width', max(0.25, min(100, $width)));
                $incident->setAttribute('timeline_duration', $startAt->diffForHumans($endAt, true));

                return $incident;
            });

        $timelineImpactSeconds = $timelineIncidents->sum(function (Incident $incident) use ($timelineStart, $timelineEnd): int {
            $startAt = $incident->started_at && $incident->started_at->gt($timelineStart)
                ? $incident->started_at
                : $timelineStart;
            $endAt = $incident->resolved_at && $incident->resolved_at->lt($timelineEnd)
                ? $incident->resolved_at
                : $timelineEnd;

            return max(0, $endAt->getTimestamp() - $startAt->getTimestamp());
        });

        $activeIncidentIds = Incident::query()->whereNull('resolved_at')->pluck('id')->values();

        return view('dashboard.incidents.index', [
            'incidents' => $incidents,
            'activeIncidentIds' => $activeIncidentIds,
            'status' => $status,
            'search' => $search,
            'activeCount' => Incident::query()->whereNull('resolved_at')->count(),
            'resolvedCount' => Incident::query()->whereNotNull('resolved_at')->count(),
            'timelineIncidents' => $timelineIncidents,
            'timelineStart' => $timelineStart,
            'timelineEnd' => $timelineEnd,
            'timelineImpactSeconds' => $timelineImpactSeconds,
            'period' => $period,
            'periodLabel' => $periodLabel,
        ]);
    }

    public function show(Incident $incident): View
    {
        $olt = Olt::query()->find($incident->olt_id);
        $incident->setAttribute('olt_name', $olt?->name ?? "OLT #{$incident->olt_id}");
        $incident->setAttribute('olt_host', $olt?->host);

        $positionKey = OltPortDescription::positionKey(
            $incident->olt_id,
            $incident->frame,
            $incident->slot,
            $incident->port
        );
        $portDescription = OltPortDescription::forPositions([[
            'olt_id' => $incident->olt_id,
            'frame' => $incident->frame,
            'slot' => $incident->slot,
            'port' => $incident->port,
        ]])->get($positionKey);

        $customers = DB::table('incident_customers')
            ->where('incident_id', $incident->id)
            ->orderBy('down_at')
            ->orderBy('ont_id')
            ->get([
                'customer_id', 'ont_id', 'down_at', 'up_at',
                'billing_fullname', 'billing_address', 'billing_branch_id',
                'billing_area_id', 'billing_area_name',
                'billing_sub_area_id', 'billing_sub_area_name',
            ])
            ->map(function (object $customer): object {
                $customer->down_at = Carbon::parse($customer->down_at);
                $customer->up_at = $customer->up_at ? Carbon::parse($customer->up_at) : null;

                return $customer;
            });

        $recoveredCount = $customers->filter(fn (object $customer): bool => $customer->up_at !== null)->count();
        $areaImpacts = $customers->groupBy(function (object $customer): string {
            return implode(':', [
                $customer->billing_area_id ?? 'unknown',
                $customer->billing_sub_area_id ?? 'unknown',
                $customer->billing_branch_id ?? 'unknown',
            ]);
        })->map(function ($items): object {
            $first = $items->first();

            return (object) [
                'area_name' => $first->billing_area_name ?: 'Area belum terpetakan',
                'sub_area_name' => $first->billing_sub_area_name ?: 'Sub-area belum terpetakan',
                'branch_id' => $first->billing_branch_id,
                'total' => $items->count(),
                'down' => $items->whereNull('up_at')->count(),
                'recovered' => $items->whereNotNull('up_at')->count(),
            ];
        })->sortByDesc('total')->values();

        return view('dashboard.incidents.show', [
            'incident' => $incident,
            'portDescription' => $portDescription,
            'customers' => $customers,
            'areaImpacts' => $areaImpacts,
            'recoveredCount' => $recoveredCount,
            'downCount' => $customers->count() - $recoveredCount,
            'durationLabel' => $incident->started_at?->diffForHumans($incident->resolved_at ?? now(), true) ?? '—',
        ]);
    }
}
