<?php

namespace App\Http\Controllers;

use App\Models\Incident;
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
            30 => '30 menit', 60 => '1 jam', 180 => '3 jam', 360 => '6 jam', 720 => '12 jam',
            1440 => '24 jam', 4320 => '3 hari', 10080 => '7 hari', 43200 => '30 hari',
            259200 => '6 bulan', 525600 => '1 tahun', default => '3 hari',
        };

        $query = Incident::query()->addSelect([
            'ports_count' => DB::table('incident_ports')->selectRaw('count(*)')->whereColumn('incident_ports.incident_id', 'incidents.id'),
            'affected_count' => DB::table('incident_customers')->selectRaw('count(*)')->whereColumn('incident_customers.incident_id', 'incidents.id'),
        ]);
        if ($status === 'active') $query->whereNull('incidents.resolved_at');
        elseif ($status === 'resolved') $query->whereNotNull('incidents.resolved_at');

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('incidents.title', 'like', "%{$search}%")
                    ->orWhere('incidents.comment', 'like', "%{$search}%")
                    ->orWhereExists(function ($ports) use ($search): void {
                        $ports->selectRaw('1')->from('incident_ports')
                            ->leftJoin('olts', 'olts.id', '=', 'incident_ports.olt_id')
                            ->whereColumn('incident_ports.incident_id', 'incidents.id')
                            ->where(function ($where) use ($search): void {
                                $where->where('olts.name', 'like', "%{$search}%")
                                    ->orWhereRaw("CONCAT(incident_ports.frame, '/', incident_ports.slot, '/', incident_ports.port) LIKE ?", ["%{$search}%"]);
                            });
                    })
                    ->orWhereExists(function ($customers) use ($search): void {
                        $customers->selectRaw('1')->from('incident_customers')
                            ->whereColumn('incident_customers.incident_id', 'incidents.id')
                            ->where('incident_customers.customer_id', 'like', "%{$search}%");
                    });
                if (ctype_digit($search)) $q->orWhere('incidents.id', (int) $search);
            });
        }

        if ($status === 'all') $query->orderByRaw('CASE WHEN incidents.resolved_at IS NULL THEN 0 ELSE 1 END');
        $incidents = $query->orderByDesc('incidents.started_at')->paginate(20)->withQueryString();
        $incidents->getCollection()->transform(function (Incident $incident): Incident {
            $ports = DB::table('incident_ports as ip')->join('olts as o', 'o.id', '=', 'ip.olt_id')
                ->where('ip.incident_id', $incident->id)
                ->get(['ip.olt_id', 'ip.frame', 'ip.slot', 'ip.port', 'ip.threshold', 'ip.started_at', 'ip.resolved_at', 'o.name as olt_name']);
            $incident->setAttribute('ports', $ports);
            $incident->setAttribute('duration_label', $incident->started_at?->diffForHumans($incident->resolved_at ?? now(), true) ?? '—');
            return $incident;
        });

        $timelineEnd = now();
        $timelineStart = $timelineEnd->copy()->subMinutes($period);
        $timelineWindowSeconds = max(1, $timelineEnd->getTimestamp() - $timelineStart->getTimestamp());
        $timelineIncidents = Incident::query()->where('started_at', '<=', $timelineEnd)
            ->where(fn (Builder $q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>=', $timelineStart))
            ->orderBy('started_at')->get(['id', 'title', 'started_at', 'resolved_at'])
            ->map(function (Incident $incident) use ($timelineStart, $timelineEnd, $timelineWindowSeconds): Incident {
                $start = $incident->started_at && $incident->started_at->gt($timelineStart) ? $incident->started_at : $timelineStart;
                $end = $incident->resolved_at && $incident->resolved_at->lt($timelineEnd) ? $incident->resolved_at : $timelineEnd;
                $incident->setAttribute('timeline_left', max(0, min(100, (($start->getTimestamp() - $timelineStart->getTimestamp()) / $timelineWindowSeconds) * 100)));
                $incident->setAttribute('timeline_width', max(0.25, min(100, (($end->getTimestamp() - $start->getTimestamp()) / $timelineWindowSeconds) * 100)));
                $incident->setAttribute('timeline_duration', $start->diffForHumans($end, true));
                return $incident;
            });
        $timelineImpactSeconds = $timelineIncidents->sum(function (Incident $incident) use ($timelineStart, $timelineEnd): int {
            $start = $incident->started_at && $incident->started_at->gt($timelineStart) ? $incident->started_at : $timelineStart;
            $end = $incident->resolved_at && $incident->resolved_at->lt($timelineEnd) ? $incident->resolved_at : $timelineEnd;
            return max(0, $end->getTimestamp() - $start->getTimestamp());
        });

        return view('dashboard.incidents.index', [
            'incidents' => $incidents,
            'activeIncidentIds' => Incident::query()->whereNull('resolved_at')->pluck('id')->values(),
            'status' => $status, 'search' => $search,
            'activeCount' => Incident::query()->whereNull('resolved_at')->count(),
            'resolvedCount' => Incident::query()->whereNotNull('resolved_at')->count(),
            'timelineIncidents' => $timelineIncidents, 'timelineStart' => $timelineStart,
            'timelineEnd' => $timelineEnd, 'timelineImpactSeconds' => $timelineImpactSeconds,
            'period' => $period, 'periodLabel' => $periodLabel,
        ]);
    }

    public function show(Incident $incident): View
    {
        $ports = DB::table('incident_ports as ip')->join('olts as o', 'o.id', '=', 'ip.olt_id')
            ->where('ip.incident_id', $incident->id)->orderBy('ip.olt_id')->orderBy('ip.frame')->orderBy('ip.slot')->orderBy('ip.port')
            ->get(['ip.olt_id', 'ip.frame', 'ip.slot', 'ip.port', 'ip.threshold', 'ip.started_at', 'ip.resolved_at', 'o.name as olt_name', 'o.host as olt_host']);
        $descriptions = OltPortDescription::forPositions($ports->map(fn ($port) => [
            'olt_id' => $port->olt_id, 'frame' => $port->frame, 'slot' => $port->slot, 'port' => $port->port,
        ]));
        $ports->transform(function ($port) use ($descriptions, $incident) {
            $key = OltPortDescription::positionKey($port->olt_id, $port->frame, $port->slot, $port->port);
            $port->description = $descriptions->get($key);
            $port->down_count = DB::table('incident_customers')->where('incident_id', $incident->id)->where('olt_id', $port->olt_id)->where('frame', $port->frame)->where('slot', $port->slot)->where('port', $port->port)->whereNull('up_at')->count();
            return $port;
        });

        $customers = DB::table('incident_customers')->where('incident_id', $incident->id)
            ->orderBy('down_at')->orderBy('olt_id')->orderBy('frame')->orderBy('slot')->orderBy('port')->orderBy('ont_id')
            ->get(['olt_id', 'frame', 'slot', 'port', 'customer_id', 'ont_id', 'down_at', 'up_at', 'billing_fullname', 'billing_branch_id', 'billing_area_id', 'billing_area_name', 'billing_sub_area_id', 'billing_sub_area_name'])
            ->map(function (object $customer): object {
                $customer->down_at = Carbon::parse($customer->down_at);
                $customer->up_at = $customer->up_at ? Carbon::parse($customer->up_at) : null;
                return $customer;
            });
        $recoveredCount = $customers->whereNotNull('up_at')->count();
        $areaImpacts = $customers->groupBy(fn (object $c) => implode(':', [$c->billing_area_id ?? 'unknown', $c->billing_sub_area_id ?? 'unknown', $c->billing_branch_id ?? 'unknown']))
            ->map(function ($items): object {
                $first = $items->first();
                return (object) ['area_name' => $first->billing_area_name ?: 'Area belum terpetakan', 'sub_area_name' => $first->billing_sub_area_name ?: 'Sub-area belum terpetakan', 'branch_id' => $first->billing_branch_id, 'total' => $items->count(), 'down' => $items->whereNull('up_at')->count(), 'recovered' => $items->whereNotNull('up_at')->count()];
            })->sortByDesc('total')->values();

        $commentsQuery = DB::table('incident_comments as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.incident_id', $incident->id)->whereNull('c.deleted_at');
        if (!auth()->user()->hasPermission('incident.comment.manage')) {
            $commentsQuery->where('c.is_internal', false);
        }
        $comments = $commentsQuery->orderBy('c.created_at')
            ->get(['c.id', 'c.user_id', 'c.body', 'c.is_internal', 'c.edited_at', 'c.created_at', 'u.name as user_name']);
        $activityLogs = DB::table('incident_activity_logs as l')
            ->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.incident_id', $incident->id)->orderByDesc('l.created_at')->limit(50)
            ->get(['l.action', 'l.description', 'l.created_at', 'u.name as user_name']);
        $assignees = DB::table('users')->orderBy('name')->get(['id', 'name']);

        return view('dashboard.incidents.show', [
            'incident' => $incident, 'ports' => $ports, 'customers' => $customers,
            'areaImpacts' => $areaImpacts, 'recoveredCount' => $recoveredCount,
            'downCount' => $customers->count() - $recoveredCount,
            'durationLabel' => $incident->started_at?->diffForHumans($incident->resolved_at ?? now(), true) ?? '—',
            'comments' => $comments, 'activityLogs' => $activityLogs, 'assignees' => $assignees,
        ]);
    }

    public function updateWorkflow(Request $request, Incident $incident)
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:180'],
            'comment' => ['nullable', 'string', 'max:5000'],
            'workflow_status' => ['required', 'in:open,investigating,monitoring,closed'],
            'mark' => ['nullable', 'in:major,minor,maintenance,false_positive'],
            'root_cause' => ['nullable', 'string', 'max:5000'],
            'resolution_notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $old = $incident->only(array_keys($data));
        $incident->fill($data)->save();
        $changed = [];
        foreach ($data as $key => $value) {
            if (($old[$key] ?? null) != ($incident->{$key} ?? null)) {
                $changed[$key] = ['old' => $old[$key] ?? null, 'new' => $incident->{$key} ?? null];
            }
        }
        if ($changed) {
            $this->recordActivity($incident, 'workflow_updated', 'Informasi dan status penanganan incident diperbarui.', $changed);
        }

        return back()->with('success', 'Informasi incident berhasil diperbarui.');
    }

    public function assign(Request $request, Incident $incident)
    {
        $data = $request->validate(['assigned_to' => ['nullable', 'integer', 'exists:users,id']]);
        $old = $incident->assigned_to;
        $incident->assigned_to = $data['assigned_to'] ?? null;
        $incident->save();
        $new = $incident->assigned_to;
        if ((string) $old !== (string) $new) {
            $names = DB::table('users')->whereIn('id', array_filter([$old, $new]))->pluck('name', 'id');
            $this->recordActivity($incident, 'assigned', 'PIC incident diperbarui.', [
                'assigned_to' => ['old' => $old ? ($names[$old] ?? $old) : null, 'new' => $new ? ($names[$new] ?? $new) : null],
            ]);
        }

        return back()->with('success', 'PIC incident berhasil diperbarui.');
    }

    public function review(Incident $incident)
    {
        $incident->forceFill(['reviewed_at' => now(), 'reviewed_by' => auth()->id()])->save();
        $this->recordActivity($incident, 'reviewed', 'Incident ditandai sudah direview.');

        return back()->with('success', 'Incident berhasil ditandai sudah direview.');
    }

    public function storeComment(Request $request, Incident $incident)
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'is_internal' => ['nullable', 'boolean'],
        ]);
        $internal = (bool) ($data['is_internal'] ?? false);
        abort_if($internal && ! $request->user()->hasPermission('incident.comment.manage'), 403);

        $commentId = DB::table('incident_comments')->insertGetId([
            'incident_id' => $incident->id, 'user_id' => $request->user()->id,
            'body' => trim($data['body']), 'is_internal' => $internal,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->recordActivity($incident, 'comment_added', 'Catatan incident ditambahkan.', ['comment_id' => $commentId]);

        return back()->with('success', 'Catatan incident berhasil ditambahkan.');
    }

    public function updateComment(Request $request, Incident $incident, int $comment)
    {
        $item = DB::table('incident_comments')->where('incident_id', $incident->id)->where('id', $comment)->whereNull('deleted_at')->first();
        abort_unless($item, 404);
        abort_unless((int) $item->user_id === (int) $request->user()->id || $request->user()->hasPermission('incident.comment.manage'), 403);
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:5000']]);
        DB::table('incident_comments')->where('id', $comment)->update([
            'body' => trim($data['body']), 'edited_at' => now(), 'updated_at' => now(),
        ]);
        $this->recordActivity($incident, 'comment_edited', 'Catatan incident diedit.', ['comment_id' => $comment]);

        return back()->with('success', 'Catatan incident berhasil diedit.');
    }

    public function deleteComment(Request $request, Incident $incident, int $comment)
    {
        abort_unless($request->user()->hasPermission('incident.comment.manage'), 403);
        $deleted = DB::table('incident_comments')->where('incident_id', $incident->id)->where('id', $comment)
            ->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now()]);
        abort_unless($deleted, 404);
        $this->recordActivity($incident, 'comment_deleted', 'Catatan incident dihapus.', ['comment_id' => $comment]);

        return back()->with('success', 'Catatan incident berhasil dihapus.');
    }

    private function recordActivity(Incident $incident, string $action, string $description, array $values = []): void
    {
        $old = $new = [];
        foreach ($values as $key => $value) {
            $old[$key] = is_array($value) ? ($value['old'] ?? null) : null;
            $new[$key] = is_array($value) ? ($value['new'] ?? null) : $value;
        }
        DB::table('incident_activity_logs')->insert([
            'incident_id' => $incident->id, 'user_id' => auth()->id(), 'action' => $action,
            'old_values' => $values ? json_encode($old) : null,
            'new_values' => $values ? json_encode($new) : null,
            'description' => $description, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

}
