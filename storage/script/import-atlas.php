<?php
// Place at storage/script/import-atlas.php; run from project root:
// php storage/script/import-atlas.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

// Standalone Eloquent model: no dependency on application model namespaces.
class AtlasImportFeature extends Model {
    protected $table = 'atlas_map_features';
    protected $guarded = [];
    protected $casts = ['geometry' => 'array', 'properties' => 'array'];
}
function pick(string $label, array $items): mixed {
    if (!$items) throw new RuntimeException("Tidak ada pilihan: $label");
    echo "\n$label\n";
    foreach ($items as $i => $item) echo ($i + 1) . ". " . $item[0] . "\n";
    while (true) {
        echo 'Pilih nomor (0 = batal): ';
        $input = fgets(STDIN);
        if ($input === false) throw new RuntimeException('Input ditutup.');
        $input = trim($input);
        if ($input === '0') throw new RuntimeException('Dibatalkan.');
        if (ctype_digit($input) && isset($items[(int)$input - 1])) return $items[(int)$input - 1][1];
        echo "Nomor tidak valid.\n";
    }
}
function geometry2d(array $g): ?array {
    $type = $g['type'] ?? '';
    $c = $g['coordinates'] ?? null;
    if (!is_array($c)) return null;
    $point = function ($p) {
        if (!is_array($p) || !isset($p[0], $p[1]) || !is_numeric($p[0]) || !is_numeric($p[1])) throw new RuntimeException('Koordinat tidak valid');
        $x = (float)$p[0]; $y = (float)$p[1];
        if (!is_finite($x) || !is_finite($y) || abs($x) > 180 || abs($y) > 90) throw new RuntimeException('Koordinat di luar rentang');
        return [$x, $y];
    };
    try {
        if ($type === 'Point') $c = $point($c);
        elseif ($type === 'LineString') {
            if (count($c) < 2) return null;
            $c = array_map($point, $c);
        } elseif ($type === 'Polygon') {
            if (!$c) return null;
            foreach ($c as &$ring) {
                if (!is_array($ring) || count($ring) < 4) return null;
                $ring = array_map($point, $ring);
                if ($ring[0] !== $ring[count($ring)-1]) return null;
            }
            unset($ring);
        } else return null;
    } catch (Throwable $e) { return null; }
    return ['type' => $type, 'coordinates' => $c];
}
try {
    $files = glob(__DIR__ . '/*.geojson') ?: [];
    sort($files, SORT_NATURAL | SORT_FLAG_CASE);
    $file = pick('File storage/script', array_map(fn($f) => [basename($f), $f], $files));
    $types = [
        ['DP (Point)', ['dp', 'Point', 'DP']],
        ['Line (LineString)', ['line', 'LineString', 'LINE']],
        ['Polygon (Polygon)', ['polygon', 'Polygon', 'POLYGON']],
        ['Cable Distribution (LineString)', ['cable_distribution', 'LineString', 'CD']],
    ];
    [$type, $geometryType, $prefix] = pick('Tipe objek', $types);
    $targetType = null;
    if ($type === 'cable_distribution') {
        $uniqueTypes = AtlasImportFeature::query()
            ->whereNotNull('type')->where('type', '<>', '')
            ->distinct()->orderBy('type')->pluck('type')->all();
        $targetType = pick('Target type (unik dari atlas_map_features.type)',
            array_map(fn($t) => [$t, $t], $uniqueTypes));
    }
    echo 'Created by (ID user): ';
    $uid = trim((string)fgets(STDIN));
    if (!ctype_digit($uid) || (int)$uid < 1) throw new RuntimeException('ID user wajib angka positif.');
    $raw = file_get_contents($file);
    if ($raw === false) throw new RuntimeException('File tidak dapat dibaca.');
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (($data['type'] ?? '') !== 'FeatureCollection' || !is_array($data['features'] ?? null)) throw new RuntimeException('GeoJSON harus FeatureCollection.');
    $seen = []; $inserted = 0; $skipped = 0;
    // Serialize imports of this script; other writers must also coordinate for strict uniqueness.
    $lock = 'atlas_geojson_import';
    $locked = DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lock]);
    if ((int)($locked->acquired ?? 0) !== 1) throw new RuntimeException('Import lain sedang berjalan.');
    try {
        $last = DB::transaction(function () use ($data, $type, $geometryType, $prefix, $targetType, $uid, &$seen, &$inserted, &$skipped) {
            $last = 0;
            $pattern = '^' . $prefix . '-PDAR-[0-9]+$';
            foreach (AtlasImportFeature::query()->where('name', 'regexp', $pattern)->pluck('name') as $name) {
                $last = max($last, (int)substr($name, strlen($prefix . '-PDAR-')));
            }
            foreach ($data['features'] as $feature) {
                if (!is_array($feature) || ($feature['type'] ?? '') !== 'Feature' || !is_array($feature['geometry'] ?? null) || ($feature['geometry']['type'] ?? '') !== $geometryType) { $skipped++; continue; }
                $geometry = geometry2d($feature['geometry']);
                if (!$geometry) { $skipped++; continue; }
                $key = json_encode($geometry, JSON_THROW_ON_ERROR);
                if (isset($seen[$key])) { $skipped++; continue; }
                $seen[$key] = true;
                $properties = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
                if ($targetType !== null) { $properties['target_type'] = $targetType; }
                $last++;
                AtlasImportFeature::create([
                    'name' => $prefix . '-PDAR-' . $last, 'type' => $type,
                    'code' => null, 'description' => null, 'geometry' => $geometry,
                    'properties' => $properties ?: null, 'created_by' => (int)$uid,
                ]);
                $inserted++;
            }
            return $last;
        });
    } finally { DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]); }
    echo "Berhasil insert: $inserted | Skip: $skipped | Nomor terakhir: $last\n";
} catch (Throwable $e) { fwrite(STDERR, "Error: " . $e->getMessage() . "\n"); exit(1); }
