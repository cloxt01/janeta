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
        'cable_adss', 'cable_aerial', 'cable_underground', 'cable_feeder', 'cable_distribution', 'cable_backbone', 'dropcore', 'other',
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

        $geometry = $this->normalizeGeometryCoordinates($data['geometry']);
        $data['geometry'] = $geometry;
        $type = $data['type'];
        $expected = in_array($type, ['cable_adss', 'cable_aerial', 'cable_underground', 'cable_feeder', 'cable_distribution', 'cable_backbone', 'dropcore'], true)
            ? 'LineString'
            : (in_array($type, ['other'], true) && $geometry['type'] !== 'Point' ? $geometry['type'] : 'Point');

        if (in_array($type, ['cable_adss', 'cable_aerial', 'cable_underground', 'cable_feeder', 'cable_distribution', 'cable_backbone', 'dropcore'], true) && $geometry['type'] !== 'LineString') {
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

    /**
     * Terima input manual latitude,longitude sekaligus koordinat GeoJSON dari
     * drawing map. Pasangan dengan nilai kedua di luar rentang latitude hanya
     * mungkin merupakan latitude,longitude, sehingga ditukar ke GeoJSON.
     */
    private function normalizeGeometryCoordinates(array $geometry): array
    {
        $normalizePosition = function (mixed $position): mixed {
            if (! is_array($position) || count($position) < 2 ||
                ! is_numeric($position[0]) || ! is_numeric($position[1])) {
                return $position;
            }

            $first = (float) $position[0];
            $second = (float) $position[1];

            // Input manual Indonesia: [latitude, longitude], mis. [-6.17, 106.58].
            // GeoJSON yang sudah benar [longitude, latitude] tetap dipertahankan.
            if (abs($first) <= 90 && abs($second) > 90 && abs($second) <= 180) {
                $position[0] = $second;
                $position[1] = $first;
            }

            return $position;
        };

        if ($geometry['type'] === 'Point') {
            $geometry['coordinates'] = $normalizePosition($geometry['coordinates']);
        } elseif ($geometry['type'] === 'LineString') {
            $geometry['coordinates'] = array_map($normalizePosition, $geometry['coordinates']);
        } elseif ($geometry['type'] === 'Polygon') {
            $geometry['coordinates'] = array_map(
                fn (array $ring) => array_map($normalizePosition, $ring),
                $geometry['coordinates']
            );
        }

        return $geometry;
    }

    private function validatePosition(mixed $position): void
    {
        if (! is_array($position) || count($position) < 2 ||
            ! is_numeric($position[0]) || ! is_numeric($position[1]) ||
            (float) $position[0] < -180 || (float) $position[0] > 180 ||
            (float) $position[1] < -90 || (float) $position[1] > 90) {
            throw ValidationException::withMessages(['geometry.coordinates' => 'Koordinat tidak valid. Input manual boleh latitude, longitude; penyimpanan menggunakan GeoJSON longitude, latitude.']);
        }
    }
}
