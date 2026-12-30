<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AreaCoordinateMappingController extends Controller
{
    public function index(): View
    {
        $areas = DB::connection('billing')->table('tbl_area')
            ->orderBy('area_name')->get(['id', 'area_name', 'area_inisial']);
        $subAreas = DB::connection('billing')->table('tbl_area_sub as sa')
            ->leftJoin('tbl_area as a', 'a.id', '=', 'sa.area_id')
            ->orderBy('a.area_name')->orderBy('sa.sub_area_name')
            ->get(['sa.id', 'sa.area_id', 'sa.sub_area_name', 'sa.total_homepass', 'a.area_name', 'a.area_inisial']);

        $coordinates = DB::table('area_coordinates')->orderBy('cluster_name')->get();
        $areaNames = $areas->keyBy('id');
        $subAreaNames = $subAreas->keyBy('id');

        $coordinates->each(function ($polygon) use ($areaNames, $subAreaNames): void {
            $mapped = $subAreaNames->get($polygon->billing_sub_area_id);
            $polygon->billing_sub_area_name = $mapped?->sub_area_name;
            $areaId = $mapped?->area_id ?? $polygon->billing_area_id;
            $polygon->billing_area_name = $areaNames->get($areaId)?->area_name;
            $polygon->mapping_target = $polygon->billing_sub_area_id ? 'sub_area' : ($polygon->billing_area_id ? 'area' : '');
            $polygon->coordinates = is_array($polygon->polygon_coordinates)
                ? $polygon->polygon_coordinates
                : (json_decode($polygon->polygon_coordinates ?: '[]', true) ?: []);
        });

        return view('dashboard.management.area-mapping', [
            'areas' => $areas,
            'subAreas' => $subAreas,
            'coordinates' => $coordinates,
            'mappedCount' => $coordinates->filter(fn ($p) => $p->billing_area_id || $p->billing_sub_area_id)->count(),
        ]);
    }

    public function update(Request $request, int $coordinate): RedirectResponse
    {
        $data = $request->validate([
            'polygon_type' => ['required', Rule::in(['kawasan', 'cluster', 'taman', 'perumahan'])],
            'mapping_target' => ['required', Rule::in(['none', 'area', 'sub_area'])],
            'billing_area_id' => ['nullable', 'required_if:mapping_target,area', 'integer', 'min:1'],
            'billing_sub_area_id' => ['nullable', 'required_if:mapping_target,sub_area', 'integer', 'min:1'],
        ]);

        $areaId = null;
        $subAreaId = null;
        if ($data['mapping_target'] === 'area') {
            $areaId = $data['billing_area_id'];
            if (! DB::connection('billing')->table('tbl_area')->where('id', $areaId)->exists()) {
                return back()->withErrors(['billing_area_id' => 'Area Billing tidak ditemukan.'])->withInput();
            }
        } elseif ($data['mapping_target'] === 'sub_area') {
            $subAreaId = $data['billing_sub_area_id'];
            $subArea = DB::connection('billing')->table('tbl_area_sub')->where('id', $subAreaId)->first(['id', 'area_id']);
            if (! $subArea) {
                return back()->withErrors(['billing_sub_area_id' => 'Sub-area Billing tidak ditemukan.'])->withInput();
            }
            $areaId = $subArea->area_id;
        }

        if (! DB::table('area_coordinates')->where('id', $coordinate)->exists()) {
            abort(404);
        }
        DB::table('area_coordinates')->where('id', $coordinate)->update([
            'polygon_type' => $data['polygon_type'],
            'billing_area_id' => $areaId,
            'billing_sub_area_id' => $subAreaId,
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Mapping polygon berhasil diperbarui.');
    }
}
