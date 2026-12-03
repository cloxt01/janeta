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
        ]);

        $status = $filters['status'] ?? 'active';
        $search = trim($filters['q'] ?? '');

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

        return view('dashboard.incidents.index', [
            'incidents' => $incidents,
            'status' => $status,
            'search' => $search,
            'activeCount' => Incident::query()->whereNull('resolved_at')->count(),
            'resolvedCount' => Incident::query()->whereNotNull('resolved_at')->count(),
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
            ->get(['customer_id', 'ont_id', 'down_at', 'up_at'])
            ->map(function (object $customer): object {
                $customer->down_at = Carbon::parse($customer->down_at);
                $customer->up_at = $customer->up_at ? Carbon::parse($customer->up_at) : null;

                return $customer;
            });

        $recoveredCount = $customers->filter(fn (object $customer): bool => $customer->up_at !== null)->count();

        return view('dashboard.incidents.show', [
            'incident' => $incident,
            'portDescription' => $portDescription,
            'customers' => $customers,
            'recoveredCount' => $recoveredCount,
            'downCount' => $customers->count() - $recoveredCount,
            'durationLabel' => $incident->started_at?->diffForHumans($incident->resolved_at ?? now(), true) ?? '—',
        ]);
    }
}
