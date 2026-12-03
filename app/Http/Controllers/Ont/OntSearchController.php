<?php

namespace App\Http\Controllers\Ont;

use App\Models\OntSnapshot;
use App\Models\OntSnapshotLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OntSearchController extends \App\Http\Controllers\Controller
{
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 3) {
            return response()->json(['data' => []]);
        }

        // escape wildcard LIKE supaya "%" / "_" yang diketik user dianggap literal
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $contains = '%'.$like.'%';
        $prefix = $like.'%';

        $rows = OntSnapshot::query()
            ->select([
                'id', 'olt_id', 'frame', 'slot', 'port', 'ont_id',
                'serial_number', 'serial_text', 'ont_model', 'description',
                'customer_id', 'customer_name', 'run_state',
                'cpu_percent', 'memory_percent', 'temperature_c', 'last_scraped_at',
            ])
            ->with('olt:id,name')
            ->where(function ($w) use ($contains) {
                $w->where('serial_number', 'like', $contains)
                    ->orWhere('serial_text', 'like', $contains)
                    ->orWhere('customer_id', 'like', $contains)
                    ->orWhere('customer_name', 'like', $contains)
                    ->orWhere('description', 'like', $contains);
            })
            // urutan relevansi: exact > prefix > sisanya
            ->orderByRaw(
                'CASE
                    WHEN serial_number = ? OR serial_text = ? OR customer_id = ? THEN 0
                    WHEN serial_number LIKE ? OR serial_text LIKE ? OR customer_id LIKE ? THEN 1
                    ELSE 2
                 END',
                [$q, $q, $q, $prefix, $prefix, $prefix]
            )
            ->orderBy('customer_name')
            ->limit(8)
            ->get()
            ->map(fn (OntSnapshot $o) => [
                'id'            => $o->id,
                'url'           => route('dashboard.ont.show', $o),
                'customer_name' => $o->customer_name,
                'customer_id'   => $o->customer_id,
                'description'   => $o->description,
                'serial_number' => $o->serial_number,
                'serial_text'   => $o->serial_text,
                'ont_model'     => $o->ont_model,
                'olt'           => $o->olt?->name,
                'position'      => "{$o->frame}/{$o->slot}/{$o->port}:{$o->ont_id}",
                'run_state'     => $o->run_state,
                'rx'            => $o->ont_rx_power_dbm,
                'last_scraped_at'    => $o->last_scraped_at?->diffForHumans(),
            ]);

        return response()->json(['data' => $rows]);
    }

    public function show(OntSnapshot $snapshot): View
    {
        $history = OntSnapshotLog::query()
            ->where('source_snapshot_id', $snapshot->id)
            ->orderByDesc('captured_at')
            ->limit(48)
            ->get([
                'captured_at',
                'cpu_percent',
                'memory_percent',
                'temperature_c',
                'ont_rx_power_dbm',
                'olt_rx_power_dbm',
                'ont_tx_power_dbm',
                'voltage_v',
                'bias_ma',
            ])
            ->reverse()
            ->values();

        return view('dashboard.ont-detail', [
            'ont' => $snapshot->load('olt'),
            'history' => $history,
        ]);
    }
}
