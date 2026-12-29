<?php

namespace App\Http\Controllers;

use App\Models\AtlasMapFeature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AtlasMapFeatureController extends Controller
{
    private const TYPES = [
        'handhole', 'closure', 'closure_dp', 'odp', 'odc', 'pole',
        'cable_feeder', 'cable_distribution', 'dropcore', 'other',
    ];

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => AtlasMapFeature::query()->latest('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', 'string', 'in:'.implode(',', self::TYPES)],
            'code' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'geometry' => ['required', 'array'],
            'geometry.type' => ['required', 'in:Point,LineString,Polygon'],
            'geometry.coordinates' => ['required', 'array', 'min:1'],
            'properties' => ['nullable', 'array'],
        ]);

        $geometry = $data['geometry'];
        $type = $data['type'];
        $expected = in_array($type, ['cable_feeder', 'cable_distribution', 'dropcore'], true)
            ? 'LineString'
            : (in_array($type, ['other'], true) && $geometry['type'] !== 'Point' ? $geometry['type'] : 'Point');

        if (in_array($type, ['cable_feeder', 'cable_distribution', 'dropcore'], true) && $geometry['type'] !== 'LineString') {
            throw ValidationException::withMessages(['geometry.type' => 'Tipe kabel harus berupa LineString.']);
        }
        if (in_array($type, ['handhole', 'closure', 'closure_dp', 'odp', 'odc', 'pole'], true) && $geometry['type'] !== 'Point') {
            throw ValidationException::withMessages(['geometry.type' => 'Objek ini harus berupa titik / Point.']);
        }
        if ($geometry['type'] === 'Point') {
            $this->validatePosition($geometry['coordinates']);
        } elseif ($geometry['type'] === 'LineString') {
            if (count($geometry['coordinates']) < 2) {
                throw ValidationException::withMessages(['geometry.coordinates' => 'Garis membutuhkan minimal dua titik.']);
            }
            foreach ($geometry['coordinates'] as $position) $this->validatePosition($position);
        } elseif ($geometry['type'] === 'Polygon') {
            $ring = $geometry['coordinates'][0] ?? [];
            if (count($ring) < 4 || $ring[0] !== $ring[count($ring) - 1]) {
                throw ValidationException::withMessages(['geometry.coordinates' => 'Polygon minimal tiga titik dan harus tertutup.']);
            }
            foreach ($ring as $position) $this->validatePosition($position);
        }

        $feature = AtlasMapFeature::create([
            ...$data,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Objek Atlas berhasil disimpan.', 'data' => $feature], 201);
    }

    public function destroy(AtlasMapFeature $feature): JsonResponse
    {
        $feature->delete();

        return response()->json(['message' => 'Objek Atlas dihapus.']);
    }

    private function validatePosition(mixed $position): void
    {
        if (! is_array($position) || count($position) < 2 ||
            ! is_numeric($position[0]) || ! is_numeric($position[1]) ||
            (float) $position[0] < -180 || (float) $position[0] > 180 ||
            (float) $position[1] < -90 || (float) $position[1] > 90) {
            throw ValidationException::withMessages(['geometry.coordinates' => 'Koordinat tidak valid. Gunakan urutan latitude, longitude pada input; peta menyimpan GeoJSON longitude, latitude.']);
        }
    }
}
