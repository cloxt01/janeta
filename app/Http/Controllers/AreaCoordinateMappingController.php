<?php

namespace App\\Http\\Controllers;

use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\View\\View;

class AreaCoordinateMappingController extends Controller
{
    public function index(): View
    {
        $areas = DB::connection('billing')->table('tbl_area')
            ->orderBy('area_name')
            ->get(['id', 'area_name']);

        $coordinates = DB::table('area_coordinates')
            ->orderBy('cluster_name')
            ->get();

        $mappedIds = $coordinates->pluck('billing_area_id')->filter()->unique();
        $customerCounts = collect();

        if ($mappedIds->isNotEmpty()) {
            try {
                $customerCounts = DB::connection('billing')->table('tbl_customers')
                    ->select('area_id')
                    ->selectRaw('COUNT(*) AS total')
                    ->whereIn(DB::raw('CAST(area_id AS UNSIGNED)'), $mappedIds)
                    ->groupBy('area_id')
                    ->get()
                    ->keyBy(fn ($row) => (string) $row->area_id);
            } catch (\\Throwable $exception) {
                report($exception);
            }
        }

        $areaNames = $areas->keyBy('id');
        $coordinates->each(function ($polygon) use ($areaNames, $customerCounts): void {
            $polygon->billing_area_name = $areaNames->get($polygon->billing_area_id)?->area_name;
            $polygon->customer_count = (int) ($customerCounts->get((string) $polygon->billing_area_id)?->total ?? 0);
            $polygon->coordinates = is_array($polygon->polygon_coordinates)
                ? $polygon->polygon_coordinates
                : (json_decode($polygon->polygon_coordinates ?: '[]', true) ?: []);
        });

        return view('dashboard.management.area-mapping', [
            'areas' => $areas,
            'coordinates' => $coordinates,
            'mappedCount' => $coordinates->whereNotNull('billing_area_id')->count(),
        ]);
    }

    public function update(Request $request, int $coordinate): RedirectResponse
    {
        $data = $request->validate([
            'billing_area_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $areaId = $data['billing_area_id'] ?? null;
        if ($areaId !== null) {
            $exists = DB::connection('billing')->table('tbl_area')->where('id', $areaId)->exists();
            if (! $exists) {
                return back()->withErrors(['billing_area_id' => 'Area Billing tidak ditemukan.'])->withInput();
            }
        }

        $updated = DB::table('area_coordinates')->where('id', $coordinate)->update([
            'billing_area_id' => $areaId,
            'updated_at' => now(),
        ]);

        if (! $updated && ! DB::table('area_coordinates')->where('id', $coordinate)->exists()) {
            abort(404);
        }

        return back()->with('success', 'Mapping polygon berhasil diperbarui.');
    }
}
