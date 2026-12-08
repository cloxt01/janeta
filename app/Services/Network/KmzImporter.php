<?php

namespace App\Services\Network;

use App\Models\Odp;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Membaca KMZ/KML masterplan dan mengekstrak titik ODP.
 *
 * Penamaan di KMZ tidak seragam (DP, ODP, ODP 1x16 (20), TUBE 1, dst.), jadi
 * yang dipakai sebagai penanda adalah NAMA FOLDER langsung dari titik, bukan
 * nama titiknya. Titik tanpa nama ("Penanda letak Tanpa Nama") tetap diimpor
 * dengan is_named = false supaya bisa dilengkapi lewat peta.
 */
class KmzImporter
{
    private const KML_NS = 'http://www.opengis.net/kml/2.2';

    /** Batas ukuran KML setelah diekstrak, sebagai pengaman zip bomb. */
    private const MAX_KML_BYTES = 64 * 1024 * 1024;

    /**
     * @return array<int, array<string, mixed>> baris siap simpan ke tabel odps
     */
    public function parse(string $path): array
    {
        $dom = new DOMDocument;

        // LIBXML_NONET: tidak mengambil resource eksternal. Entity tidak diekspansi.
        if (! @$dom->loadXML($this->readKml($path), LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR)) {
            throw new RuntimeException('KML tidak valid atau rusak.');
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('k', self::KML_NS);

        $root = $xpath->query('/k:kml/k:Document | /k:kml/k:Folder')->item(0);

        if (! $root instanceof DOMElement) {
            throw new RuntimeException('Struktur KML tidak dikenali (Document/Folder tidak ditemukan).');
        }

        $rows = [];
        $this->walk($root, $xpath, [$this->name($root, $xpath)], $rows);

        return array_values($rows);
    }

    /**
     * Impor ke database (idempoten: dicocokkan lewat source_hash).
     *
     * @return int jumlah baris yang diproses
     */
    public function import(string $path): int
    {
        $rows = $this->parse($path);
        $now = now();

        foreach (array_chunk($rows, 500) as $chunk) {
            $chunk = array_map(fn (array $r) => $r + [
                'imported_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk);

            // olt_name & pon_port sengaja tidak ditimpa: itu hasil pemetaan, bukan data KMZ.
            Odp::upsert(
                $chunk,
                ['source_hash'],
                ['branch', 'rk', 'out_port', 'cluster', 'kind', 'name', 'is_named', 'splitter',
                    'latitude', 'longitude', 'folder_path', 'imported_at', 'updated_at']
            );
        }

        return count($rows);
    }

    /**
     * Ringkasan untuk laporan command.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function summarize(array $rows): array
    {
        $by = fn (string $key) => collect($rows)->groupBy(fn ($r) => $r[$key] ?? '(kosong)')->map->count()->sortDesc()->all();

        return [
            'total' => count($rows),
            'named' => count(array_filter($rows, fn ($r) => $r['is_named'])),
            'unnamed' => count(array_filter($rows, fn ($r) => ! $r['is_named'])),
            'branch' => $by('branch'),
            'kind' => $by('kind'),
            'splitter' => $by('splitter'),
            'rk' => $by('rk'),
            'cluster' => array_slice($by('cluster'), 0, 15, true),
        ];
    }

    private function walk(DOMElement $node, DOMXPath $xpath, array $path, array &$rows): void
    {
        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->namespaceURI !== self::KML_NS) {
                continue;
            }

            if (in_array($child->localName, ['Folder', 'Document'], true)) {
                $this->walk($child, $xpath, [...$path, $this->name($child, $xpath)], $rows);

                continue;
            }

            if ($child->localName !== 'Placemark') {
                continue;
            }

            $row = $this->placemark($child, $xpath, $path);

            if ($row !== null) {
                $rows[$row['source_hash']] = $row;
            }
        }
    }

    /** @param  string[]  $path */
    private function placemark(DOMElement $pm, DOMXPath $xpath, array $path): ?array
    {
        $coords = $xpath->query('k:Point/k:coordinates', $pm)->item(0)?->textContent;

        if ($coords === null) {
            return null; // garis (kabel) dan polygon tidak relevan untuk tabel odps
        }

        $leaf = end($path) ?: '';
        $kind = $this->kind($leaf);

        if ($kind === null) {
            return null; // tiang, closure, HH, dll.
        }

        [$lon, $lat] = array_map('floatval', array_pad(explode(',', trim($coords)), 2, 0));

        if ($lat === 0.0 && $lon === 0.0) {
            return null;
        }

        $rawName = trim($this->name($pm, $xpath));
        $named = $rawName !== '' && ! preg_match('/^(penanda letak|untitled)/i', $rawName);
        $folderPath = implode(' > ', array_slice($path, 1));

        return [
            'source_hash' => sha1(implode('|', [$folderPath, $rawName, round($lat, 6), round($lon, 6)])),
            'branch' => $this->branch($path),
            'rk' => $this->rk($path),
            'out_port' => $this->outPort($path),
            'cluster' => $this->cluster($path),
            'kind' => $kind,
            'name' => $named ? $rawName : null,
            'is_named' => $named,
            'splitter' => $this->splitter($leaf),
            'latitude' => $lat,
            'longitude' => $lon,
            'folder_path' => $folderPath,
        ];
    }

    /**
     * Nama cluster/kawasan: folder bermakna terdekat di atas folder ODP.
     * Folder generik (DP, ODP, FO DISTRIBUSI, kode RK) dilewati, dan awalan
     * "OUT n" dibuang ("OUT 5 Bugel Mas Indah" -> "Bugel Mas Indah").
     *
     * @param  string[]  $path
     */
    private function cluster(array $path): ?string
    {
        for ($i = count($path) - 2; $i >= 1; $i--) {
            $segment = trim(preg_replace('/^\s*OUT\s*\d+\s*/i', '', preg_replace('/\.kmz$/i', '', $path[$i])));

            if ($segment === '' || preg_match(
                '/^(odp|dp|tube|fo\b|rk$|distribusi|jalur|akses|kabel|\d+\s*(core|c)\b|(JLN|JGK)-DTI-B\d+|new branch|ftth|masterplan)/i',
                $segment
            )) {
                continue;
            }

            return $segment;
        }

        return null;
    }

    private function kind(string $folder): ?string
    {
        return match (true) {
            (bool) preg_match('/^\s*odp\b/i', $folder) => 'odp',
            (bool) preg_match('/^\s*dp\b/i', $folder) => 'dp',
            (bool) preg_match('/^\s*tube\b/i', $folder) => 'tube',
            default => null,
        };
    }

    private function splitter(string $folder): ?string
    {
        return preg_match('/1\s*[x:×]\s*(8|16)\b/i', $folder, $m) ? '1:'.$m[1] : null;
    }

    /** @param  string[]  $path */
    private function branch(array $path): ?string
    {
        foreach ($path as $segment) {
            if (preg_match('/JGK-DTI|DUTA INDAH/i', $segment)) {
                return 'DTI';
            }

            if (preg_match('/batavia/i', $segment)) {
                return 'BATAVIA';
            }
        }

        return null;
    }

    /** @param  string[]  $path */
    private function rk(array $path): ?string
    {
        foreach ($path as $segment) {
            if (preg_match('/^(JLN|JGK)-DTI-B\d+/i', trim($segment), $m)) {
                return strtoupper($m[0]);
            }
        }

        return null;
    }

    /** @param  string[]  $path */
    private function outPort(array $path): ?string
    {
        foreach ($path as $segment) {
            if (preg_match('/^\s*OUT\s*(\d+)/i', $segment, $m)) {
                return 'OUT '.$m[1];
            }
        }

        return null;
    }

    private function name(DOMElement $node, DOMXPath $xpath): string
    {
        return trim((string) $xpath->query('k:name', $node)->item(0)?->textContent);
    }

    private function readKml(string $path): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("File tidak ditemukan atau tidak bisa dibaca: {$path}");
        }

        if (! str_ends_with(strtolower($path), '.kmz')) {
            return (string) file_get_contents($path, false, null, 0, self::MAX_KML_BYTES);
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('KMZ tidak bisa dibuka (bukan zip yang valid).');
        }

        try {
            $entry = null;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);

                if ($stat !== false && str_ends_with(strtolower($stat['name']), '.kml')) {
                    // doc.kml adalah entri utama; pilih itu bila ada.
                    if ($entry === null || strtolower(basename($stat['name'])) === 'doc.kml') {
                        $entry = $stat;
                    }
                }
            }

            if ($entry === null) {
                throw new RuntimeException('KMZ tidak berisi file .kml.');
            }

            if ($entry['size'] > self::MAX_KML_BYTES) {
                throw new RuntimeException('KML di dalam KMZ terlalu besar.');
            }

            return (string) $zip->getFromName($entry['name']);
        } finally {
            $zip->close();
        }
    }
}
