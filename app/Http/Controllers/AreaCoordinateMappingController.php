<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AreaCoordinateMappingController extends Controller
{
    public function index(): View
    {
        $subAreas = DB::connection('billing')->table('tbl_area_sub as sa')
            ->leftJoin('tbl_area as a', 'a.id', '=', 'sa.area_id')
            ->orderBy('a.area_name')
            ->orderBy('sa.sub_area_name')
            ->get(['sa.id', 'sa.area_id', 'sa.sub_area_name', 'sa.total_homepass', 'a.area_name', 'a.area_inisial']);

        $coordinates = DB::table('area_coordinates')->orderBy('cluster_name')->get();
        $subAreaNames = $subAreas->keyBy('id');

        $coordinates->each(function ($polygon) use ($subAreaNames): void {
            $mapped = $subAreaNames->get($polygon->billing_sub_area_id);
            $polygon->billing_sub_area_name = $mapped?->sub_area_name;
            $polygon->billing_area_id = $mapped?->area_id;
            $polygon->billing_area_name = $mapped?->area_name;
            $polygon->coordinates = is_array($polygon->polygon_coordinates)
                ? $polygon->polygon_coordinates
                : (json_decode($polygon->polygon_coordinates ?: '[]', true) ?: []);
        });

        return view('dashboard.management.area-mapping', [
            'subAreas' => $subAreas,
            'coordinates' => $coordinates,
            'mappedCount' => $coordinates->whereNotNull('billing_sub_area_id')->count(),
        ]);
    }

    public function update(Request $request, int $coordinate): RedirectResponse
    {
        $data = $request->validate([
            'billing_sub_area_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $subAreaId = $data['billing_sub_area_id'] ?? null;
        if ($subAreaId !== null && ! DB::connection('billing')->table('tbl_area_sub')->where('id', $subAreaId)->exists()) {
            return back()->withErrors(['billing_sub_area_id' => 'Sub-area Billing tidak ditemukan.'])->withInput();
        }

        $updated = DB::table('area_coordinates')->where('id', $coordinate)->update([
            'billing_sub_area_id' => $subAreaId,
            'updated_at' => now(),
        ]);

        if (! $updated && ! DB::table('area_coordinates')->where('id', $coordinate)->exists()) {
            abort(404);
        }

        return back()->with('success', 'Mapping polygon ke sub-area Billing berhasil diperbarui.');
    }
}
