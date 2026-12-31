<?php

namespace App\Http\Controllers;

use App\Models\AtlasMapFeature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AtlasCableController extends Controller
{
    private function node(string $type, int $id): ?array
    {
        if ($type === 'rk') {
            $rk = DB::connection('billing')->table('tbl_rk')->where('id', $id)->first();
            return $rk ? ['type' => 'rk', 'id' => $id, 'name' => $rk->rk_name] : null;
        }
        $feature = AtlasMapFeature::query()->whereIn('type', ['dp', 'odp', 'closure_dp', 'closure', 'subduct_access', 'handhole'])
            ->find($id);
        if (!$feature || ($type === 'closure' && $feature->type !== 'closure') || ($type === 'handhole' && $feature->type !== 'handhole') || ($type === 'dp' && !in_array($feature->type, ['dp', 'odp', 'closure_dp'], true))
            || ($type === 'subduct' && $feature->type !== 'subduct_access')) {
            return null;
        }
        return ['type' => $type, 'id' => $id, 'name' => $feature->name];
    }

    public function index()
    {
        $nodes = [];
        foreach (DB::connection('billing')->table('tbl_rk')->get(['id', 'rk_name', 'latitude', 'longitude']) as $rk) {
            $nodes[] = ['type' => 'rk', 'id' => (int) $rk->id, 'name' => $rk->rk_name, 'coordinates' => is_numeric($rk->longitude) && is_numeric($rk->latitude) ? [(float) $rk->longitude, (float) $rk->latitude] : null];
        }
        foreach (AtlasMapFeature::query()->whereIn('type', ['dp', 'odp', 'closure_dp', 'closure', 'subduct_access', 'handhole'])->get(['id', 'name', 'type', 'geometry']) as $f) {
            $nodes[] = ['type' => $f->type === 'subduct_access' ? 'subduct' : (in_array($f->type, ['handhole', 'closure'], true) ? $f->type : 'dp'), 'id' => (int) $f->id, 'name' => $f->name, 'coordinates' => $f->geometry['coordinates'] ?? null];
        }
        $lookup = collect($nodes)->keyBy(fn ($n) => $n['type'].':'.$n['id']);
        $cables = DB::table('atlas_cables')->orderBy('id')->get()->map(function ($c) use ($lookup) {
            $c->geometry = json_decode($c->geometry, true);
            $c->source = $lookup->get($c->source_type.':'.$c->source_id);
            $c->destination = $lookup->get($c->destination_type.':'.$c->destination_id);
            return $c;
        });
        return response()->json(['nodes' => $nodes, 'data' => $cables]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:160',
            'type' => 'required|in:backbone,feeder,distribution,subduct_access',
            'source_type' => 'required|in:rk,dp,subduct,handhole,closure',
            'source_id' => 'required|integer|min:1',
            'destination_type' => 'required|in:rk,dp,subduct,handhole,closure',
            'destination_id' => 'required|integer|min:1',
            'cores' => 'nullable|integer|min:1|max:10000',
            'status' => 'required|in:active,planned,damaged,retired',
            'description' => 'nullable|string|max:1000',
            'geometry' => 'required|array',
            'geometry.type' => 'required|in:LineString',
            'geometry.coordinates' => 'required|array|min:2|max:10000',
        ]);
        $pairs = ['backbone' => [['rk', 'rk']], 'feeder' => [['rk', 'handhole'], ['rk', 'dp']], 'distribution' => [['rk', 'dp'], ['handhole', 'dp'], ['rk', 'closure'], ['handhole', 'closure']], 'subduct_access' => [['subduct', 'dp']]];
        if (!in_array([$data['source_type'], $data['destination_type']], $pairs[$data['type']], true)) {
            throw ValidationException::withMessages(['type' => 'Tipe endpoint tidak sesuai jenis kabel.']);
        }
        if ($data['source_type'] === $data['destination_type'] && (int) $data['source_id'] === (int) $data['destination_id']) {
            throw ValidationException::withMessages(['destination_id' => 'Asal dan tujuan harus berbeda.']);
        }
        foreach (['source', 'destination'] as $side) {
            if (!$this->node($data[$side.'_type'], (int) $data[$side.'_id'])) {
                throw ValidationException::withMessages([$side.'_id' => 'Endpoint tidak ditemukan.']);
            }
        }
        foreach ($data['geometry']['coordinates'] as $p) {
            if (!is_array($p) || count($p) !== 2 || !is_numeric($p[0] ?? null) || !is_numeric($p[1] ?? null)
                || abs((float) $p[0]) > 180 || abs((float) $p[1]) > 90) {
                throw ValidationException::withMessages(['geometry' => 'Gunakan koordinat GeoJSON [longitude, latitude].']);
            }
        }
        $data['geometry'] = json_encode($data['geometry'], JSON_THROW_ON_ERROR);
        $data['created_by'] = $request->user()->id;
        $id = DB::table('atlas_cables')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        return response()->json(['id' => $id], 201);
    }

    public function destroy(int $cable)
    {
        abort_unless(DB::table('atlas_cables')->where('id', $cable)->delete(), 404);
        return response()->json(['message' => 'Kabel dihapus.']);
    }
}
