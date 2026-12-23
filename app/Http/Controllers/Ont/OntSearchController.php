<?php

namespace App\\Http\\Controllers\\Ont;

use App\\Models\\OntSnapshot;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\View\\View;

class OntSearchController extends \\App\\Http\\Controllers\\Controller
{
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 3) {
            return response()->json(['data' => []]);
        }

        $mode = $request->query('mode');
        $like = str_replace(['\\\\', '%', '_'], ['\\\\\\\\', '\\\\%', '\\\\_'], $q);
        $prefix = $like . '%';
        $contains = '%' . $like . '%';

        // Build only the columns allowed by the selected search mode.
        $applySearchColumns = static function ($query, string $operator, string $value) use ($mode): void {
            $columns = match ($mode) {
                'serial' => ['serial_number'],
                'description' => ['description'],
                default => ['serial_number', 'customer_id', 'customer_name', 'description'],
            };

            $query->where(function ($where) use ($columns, $operator, $value) {
                foreach ($columns as $index => $column) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $where->{$method}($column, $operator, $value);
                }
            });
        };

        // Keep the selected fields narrow; avoid loading the full snapshot row.
        $baseQuery = static function () {
            return OntSnapshot::query()
                ->select([
                    'id', 'olt_id', 'frame', 'slot', 'port', 'ont_id',
                    'serial_number', 'ont_model', 'description',
                    'customer_id', 'customer_name', 'run_state', 'last_scraped_at',
                ])
                ->with('olt:id,name');
        };

        // 1) Exact match first: this is the cheapest and most useful result.
        $exact = $baseQuery()
            ->where(function ($where) use ($q, $mode) {
                if ($mode === 'serial') {
                    $where->where('serial_number', strtoupper($q));
                    return;
                }

                if ($mode === 'description') {
                    $where->where('description', $q);
                    return;
                }

                $where->where('serial_number', strtoupper($q))
                    ->orWhere('customer_id', $q)
                    ->orWhere('description', $q);
            })
            ->limit(8)
            ->get();

        $rows = $exact->keyBy('id');

        // 2) Prefix match next. B-tree indexes can help with LIKE 'term%'.
        if ($rows->count() < 8) {
            $prefixQuery = $baseQuery();
            $applySearchColumns($prefixQuery, 'like', $prefix);

            $prefixRows = $prefixQuery
                ->whereNotIn('id', $rows->keys())
                ->orderBy('customer_name')
                ->limit(8 - $rows->count())
                ->get();

            $rows = $rows->union($prefixRows->keyBy('id'));
        }

        // 3) Contains search is a compatibility fallback, only when needed.
        // Leading-wildcard LIKE is intentionally not the first query.
        if ($rows->count() < 8) {
            $containsQuery = $baseQuery();
            $applySearchColumns($containsQuery, 'like', $contains);

            $containsRows = $containsQuery
                ->whereNotIn('id', $rows->keys())
                ->orderByRaw(
                    'CASE WHEN serial_number LIKE ? OR customer_id LIKE ? THEN 0 ELSE 1 END',
                    [$prefix, $prefix]
                )
                ->orderBy('customer_name')
                ->limit(8 - $rows->count())
                ->get();

            $rows = $rows->union($containsRows->keyBy('id'));
        }

        $data = $rows->take(8)->values()->map(fn (OntSnapshot $o) => [
            'id' => $o->id,
            'url' => route('dashboard.ont.show', $o),
            'customer_name' => $o->customer_name,
            'customer_id' => $o->customer_id,
            'description' => $o->description,
            'serial_number' => $o->serial_number,
            'ont_model' => $o->ont_model,
            'olt' => $o->olt?->name,
            'position' => "{$o->frame}/{$o->slot}/{$o->port}:{$o->ont_id}",
            'run_state' => $o->run_state,
            'last_scraped_at' => $o->last_scraped_at?->diffForHumans(),
        ]);

        return response()->json(['data' => $data]);
    }

    public function show(OntSnapshot $snapshot): View
    {
        return view('dashboard.ont-detail', [
            'ont' => $snapshot->load('olt'),
        ]);
    }
}
