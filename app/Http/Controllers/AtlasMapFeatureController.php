<?php

namespace App\Http\Controllers;

use App\Models\AtlasMapFeature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;

class AtlasMapFeatureController extends Controller
{
    private const TYPES = [
        'handhole', 'closure', 'closure_dp', 'dp', 'odp', 'odc', 'pole',
        'cable_adss', 'cable_aerial', 'cable_underground', 'cable_feeder', 'cable_distribution', 'cable_backbone', 'dropcore', 'subduct_access', 'other',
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

        if (in_array($type, ['cable_adss', 'cable_aerial', 'cable_underground', 'cable_feeder', 'cable_distribution', 'cable_backbone', 'dropcore', 'subduct_access'], true) && $geometry['type'] !== 'LineString') {
            throw ValidationException::withMessages(['geometry.type' => 'Tipe kabel atau subduct access harus berupa LineString.']);
        }
        if (in_array($type, ['handhole', 'closure', 'closure_dp', 'dp', 'odp', 'odc', 'pole'], true) && $geometry['type'] !== 'Point') {
            throw ValidationException::withMessages(['geometry.type' => 'Objek ini harus berupa titik / Point.']);
        }
        if ($geometry['type'] === 'Point') {
            $this->validatePosition($geometry['coordinates']);
        } elseif ($geometry['type'] === 'LineString') {
            if (count($geometry['coordinates']) < 2) {
                throw ValidationException::withMessages(['geometry.coordinates' => 'Garis membutuhkan minimal dua titik.']);
            }
            foreach ($geometry['coordinates'] as $position) {
                $this->validatePosition($position);
            }
        } elseif ($geometry['type'] === 'Polygon') {
            $ring = $geometry['coordinates'][0] ?? [];
            if (count($ring) < 4 || $ring[0] !== $ring[count($ring) - 1]) {
                throw ValidationException::withMessages(['geometry.coordinates' => 'Polygon minimal tiga titik dan harus tertutup.']);
            }
            foreach ($ring as $position) {
                $this->validatePosition($position);
            }
        }

        $feature = AtlasMapFeature::create([
            ...$data,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Objek Atlas berhasil disimpan.', 'data' => $feature], 201);
    }

    /**
     * Import Point, LineString, Polygon, and MultiPolygon features as DP Points.
     * Lines are reduced to their length midpoint; polygon boundaries use a centroid.
     * Original properties
     * and source geometry type are retained in the feature properties.
     */
    public function importGeoJson(Request $request): JsonResponse
    {
        $request->validate([
            'geojson' => ['required', 'file', 'mimes:json,geojson,txt', 'max:20480'],
        ]);

        try {
            $document = json_decode($request->file('geojson')->get(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['geojson' => 'File GeoJSON tidak berisi JSON yang valid.']);
        }

        if (($document['type'] ?? null) !== 'FeatureCollection' || ! is_array($document['features'] ?? null)) {
            throw ValidationException::withMessages(['geojson' => 'Format harus berupa GeoJSON FeatureCollection.']);
        }

        if (count($document['features']) > 10000) {
            throw ValidationException::withMessages(['geojson' => 'Maksimal 10.000 feature dalam satu kali import.']);
        }

        $prepared = [];
        $skipped = 0;

        foreach ($document['features'] as $index => $feature) {
            $geometry = $feature['geometry'] ?? null;
            $geometryType = $geometry['type'] ?? null;
            $coordinates = $geometry['coordinates'] ?? null;
            $point = null;

            if ($geometryType === 'Point' && is_array($coordinates)) {
                $point = $this->validPoint($coordinates);
            } elseif ($geometryType === 'LineString' && is_array($coordinates)) {
                $point = $this->lineMidpoint($coordinates);
            } elseif ($geometryType === 'Polygon' && is_array($coordinates)) {
                $point = $this->polygonCentroid($coordinates);
            } elseif ($geometryType === 'MultiPolygon' && is_array($coordinates)) {
                $point = $this->multiPolygonCentroid($coordinates);
            }

            if ($point === null) {
                $skipped++;
                continue;
            }

            $properties = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $name = trim((string) ($properties['name'] ?? $properties['title'] ?? $feature['id'] ?? ''));
            if ($name === '') {
                $name = 'DP Import '.($index + 1);
            }

            $description = trim((string) ($properties['description'] ?? ''));
            $prepared[] = [
                'name' => mb_substr($name, 0, 160),
                'type' => 'dp',
                'code' => isset($properties['code']) ? mb_substr((string) $properties['code'], 0, 100) : null,
                'description' => $description !== '' ? mb_substr($description, 0, 1000) : null,
                'geometry' => ['type' => 'Point', 'coordinates' => $point],
                'properties' => [
                    'source' => 'geojson_import',
                    'source_geometry_type' => $geometryType,
                    'source_feature_id' => $feature['id'] ?? null,
                    'source_properties' => $properties,
                ],
            ];
        }

        if (! $prepared) {
            throw ValidationException::withMessages(['geojson' => 'Tidak ditemukan feature Point atau Polygon dengan koordinat valid.']);
        }

        $created = 0;
        $updated = 0;
        DB::transaction(function () use ($prepared, $request, &$created, &$updated): void {
            $existing = AtlasMapFeature::query()
                ->where('type', 'dp')
                ->get(['id', 'name', 'geometry'])
                ->keyBy(fn (AtlasMapFeature $row) => $this->dpImportKey($row->name, $row->geometry));

            foreach ($prepared as $row) {
                $key = $this->dpImportKey($row['name'], $row['geometry']);
                $match = $existing->get($key);
                $attributes = [...$row, 'created_by' => $request->user()->id];

                if ($match) {
                    $match->update($attributes);
                    $updated++;
                } else {
                    $created++;
                    $match = AtlasMapFeature::create($attributes);
                    $existing->put($key, $match);
                }
            }
        });

        return response()->json([
            'message' => 'Import GeoJSON selesai. Semua titik tersimpan sebagai DP.',
            'data' => [
                'total' => count($prepared),
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
            ],
        ]);
    }

    public function destroy(AtlasMapFeature $feature): JsonResponse
    {
        $feature->delete();

        return response()->json(['message' => 'Objek Atlas dihapus.']);
    }

    private function dpImportKey(string $name, mixed $geometry): string
    {
        $coordinates = is_array($geometry) ? ($geometry['coordinates'] ?? []) : [];
        return mb_strtolower(trim($name)).'|'.round((float) ($coordinates[0] ?? 0), 7).'|'.round((float) ($coordinates[1] ?? 0), 7);
    }

    private function validPoint(array $position): ?array
    {
        if (count($position) < 2 || ! is_numeric($position[0]) || ! is_numeric($position[1])) {
            return null;
        }

        $longitude = (float) $position[0];
        $latitude = (float) $position[1];

        return abs($longitude) <= 180 && abs($latitude) <= 90
            ? [$longitude, $latitude]
            : null;
    }

    /** Return [longitude, latitude] centroid and the polygon's absolute area. */
    private function ringCentroid(array $ring): ?array
    {
        $points = [];
        foreach ($ring as $position) {
            $point = is_array($position) ? $this->validPoint($position) : null;
            if ($point !== null) {
                $points[] = $point;
            }
        }

        if (count($points) < 3) {
            return null;
        }

        $area2 = 0.0;
        $cx = 0.0;
        $cy = 0.0;
        $count = count($points);
        for ($i = 0; $i < $count; $i++) {
            [$x1, $y1] = $points[$i];
            [$x2, $y2] = $points[($i + 1) % $count];
            $cross = ($x1 * $y2) - ($x2 * $y1);
            $area2 += $cross;
            $cx += ($x1 + $x2) * $cross;
            $cy += ($y1 + $y2) * $cross;
        }

        if (abs($area2) < 1.0e-12) {
            return [
                array_sum(array_column($points, 0)) / $count,
                array_sum(array_column($points, 1)) / $count,
            ];
        }

        return [$cx / (3 * $area2), $cy / (3 * $area2)];
    }

    /** Return the geographic midpoint along a LineString's total length. */
    private function lineMidpoint(array $coordinates): ?array
    {
        $points = [];
        foreach ($coordinates as $position) {
            $point = is_array($position) ? $this->validPoint($position) : null;
            if ($point !== null) {
                $points[] = $point;
            }
        }

        if (count($points) < 2) {
            return null;
        }

        $segments = [];
        $totalLength = 0.0;
        for ($i = 0, $count = count($points) - 1; $i < $count; $i++) {
            $dx = $points[$i + 1][0] - $points[$i][0];
            $dy = $points[$i + 1][1] - $points[$i][1];
            $length = hypot($dx, $dy);
            $segments[] = $length;
            $totalLength += $length;
        }

        if ($totalLength <= 0.0) {
            return $points[0];
        }

        $target = $totalLength / 2;
        foreach ($segments as $i => $length) {
            if ($target <= $length || $i === count($segments) - 1) {
                $ratio = $length > 0.0 ? min(1.0, $target / $length) : 0.0;
                return [
                    $points[$i][0] + (($points[$i + 1][0] - $points[$i][0]) * $ratio),
                    $points[$i][1] + (($points[$i + 1][1] - $points[$i][1]) * $ratio),
                ];
            }
            $target -= $length;
        }

        return null;
    }

    private function polygonCentroid(array $polygon): ?array
    {
        return isset($polygon[0]) && is_array($polygon[0])
            ? $this->ringCentroid($polygon[0])
            : null;
    }

    private function multiPolygonCentroid(array $polygons): ?array
    {
        $weightedX = 0.0;
        $weightedY = 0.0;
        $totalWeight = 0.0;

        foreach ($polygons as $polygon) {
            $ring = $polygon[0] ?? null;
            if (! is_array($ring)) {
                continue;
            }

            $centroid = $this->ringCentroid($ring);
            if ($centroid === null) {
                continue;
            }

            $weight = max(1.0e-12, abs($this->ringArea($ring)));
            $weightedX += $centroid[0] * $weight;
            $weightedY += $centroid[1] * $weight;
            $totalWeight += $weight;
        }

        return $totalWeight > 0
            ? [$weightedX / $totalWeight, $weightedY / $totalWeight]
            : null;
    }

    private function ringArea(array $ring): float
    {
        $points = array_values(array_filter(array_map(
            fn ($position) => is_array($position) ? $this->validPoint($position) : null,
            $ring
        )));
        $area = 0.0;
        for ($i = 0, $count = count($points); $i < $count; $i++) {
            [$x1, $y1] = $points[$i];
            [$x2, $y2] = $points[($i + 1) % $count];
            $area += ($x1 * $y2) - ($x2 * $y1);
        }

        return $area / 2;
    }

    /**
     * Manual input may be latitude,longitude. GeoJSON stays longitude,latitude.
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
