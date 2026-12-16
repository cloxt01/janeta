<?php

namespace App\Scraper\Huawei;

/**
 * Parser output CLI Huawei MA5800. Tanpa dependensi Laravel agar mudah di-unit-test.
 * Berbasis pasangan "Key : Value" dan tabel; toleran terhadap spasi/urutan baris.
 */
final class HuaweiParser
{
    /** label (lowercase) => [field, type] — urutan penting: yang belakangan menang. */
    private const DETAIL_MAP = [
        'control flag' => ['control_flag', 'string'],
        'run state' => ['run_state', 'string'],
        'description' => ['description', 'string'],
        'ont distance(m)' => ['distance_m', 'int'],
        'temperature' => ['temperature_c', 'float'],
        'last down cause' => ['last_down_cause', 'string'],
        'last up time' => ['last_up_time', 'string'],
        'last down time' => ['last_down_time', 'string'],
    ];

    private const OPTICAL_MAP = [
        'rx optical power(dbm)' => ['ont_rx_power_dbm', 'float'],
        'tx optical power(dbm)' => ['ont_tx_power_dbm', 'float'],
        'laser bias current(ma)' => ['bias_ma', 'float'],
        'temperature(c)' => ['temperature_c', 'float'],
        'voltage(v)' => ['voltage_v', 'float'],
        'olt rx ont optical power(dbm)' => ['olt_rx_power_dbm', 'float'],
    ];

    public function failureMessage(string $out): ?string
    {
        foreach (explode("\n", $out) as $line) {
            $t = trim($line);
            if ($t !== '' && preg_match('/^(Failure:|Error:|% |Unknown command|Parameter error)/i', $t)) {
                return $t;
            }
        }

        return null;
    }

    public function isFailure(string $out): bool
    {
        return $this->failureMessage($out) !== null;
    }

    /** @return array<string,string> key lowercase => value (kemunculan pertama) */
    public function parseKeyValue(string $out): array
    {
        $kv = [];
        foreach (explode("\n", $out) as $line) {
            if (! preg_match('/^\s*([A-Za-z][^:]{0,60}?)\s*:\s*(.*?)\s*$/', $line, $m)) {
                continue;
            }
            $key = strtolower(preg_replace('/\s+/', ' ', trim($m[1])));
            if ($key === 'command') {
                continue;
            }
            if (! array_key_exists($key, $kv)) {
                $kv[$key] = $m[2];
            }
        }

        return $kv;
    }

    /** Output `display ont info by-sn ...` / `display ont info F S P ONT`. */
    public function parseOntDetail(string $out): array
    {
        $kv = $this->parseKeyValue($out);
        if (! $kv) {
            return [];
        }

        $ont = [];
        if (isset($kv['f/s/p']) && preg_match('#(\d+)\s*/\s*(\d+)\s*/\s*(\d+)#', $kv['f/s/p'], $m)) {
            $ont['frame'] = (int) $m[1];
            $ont['slot'] = (int) $m[2];
            $ont['port'] = (int) $m[3];
        }
        if (isset($kv['ont-id']) && ctype_digit($kv['ont-id'])) {
            $ont['ont_id'] = (int) $kv['ont-id'];
        }
        if (isset($kv['sn']) && preg_match('/^([0-9A-F]{16})(?:\s*\((.+)\))?/i', $kv['sn'], $m)) {
            $ont['serial_number'] = strtoupper($m[1]);
        }
        foreach (self::DETAIL_MAP as $label => [$field, $type]) {
            if (array_key_exists($label, $kv)) {
                $val = $this->cast($kv[$label], $type);
                if ($val !== null || ! isset($ont[$field])) {
                    $ont[$field] = $val;
                }
            }
        }
        $ont['raw'] = $kv;

        return $ont;
    }

    /** Output `display ont info F S P all` → baris per ONT. */
    public function parseOntPortTable(string $out): array
    {
        $rows = [];
        foreach (explode("\n", $out) as $line) {
            if (! preg_match('#^\s*(\d+)\s*/\s*(\d+)\s*/\s*(\d+)\s+(\d+)\s+([0-9A-Fa-f]{16})\s*(.*)$#', $line, $m)) {
                continue;
            }
            $t = preg_split('/\s+/', trim($m[6]), -1, PREG_SPLIT_NO_EMPTY);
            $row = [
                'frame' => (int) $m[1], 'slot' => (int) $m[2], 'port' => (int) $m[3],
                'ont_id' => (int) $m[4], 'serial_number' => strtoupper($m[5]),
                'control_flag' => $t[0] ?? null, 'run_state' => $t[1] ?? null,
            ];
            $rest = array_slice($t, 4);
            if ($rest && preg_match('/^(yes|no)$/i', $rest[0])) {   // kolom "Protect side"
                array_shift($rest);
            }
            $desc = trim(implode(' ', $rest));
            if ($desc !== '' && $desc !== '-') {
                $row['description'] = $desc;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Output Huawei display ont info summary F/S/P.
     * Ambil status, identitas, jarak, deskripsi, serta RX/TX optical power dari tabel summary.
     */
    public function parseOntSummary(string $out): array
    {
        $rows = [];

        foreach (explode("\n", $out) as $line) {
            if (! preg_match(
                '/^\s*(\d+)\s+(online|offline)\s+(\d{2}-\d{2}-\d{4}\s+\d{2}:\d{2}:\d{2}|-)\s+(\d{2}-\d{2}-\d{4}\s+\d{2}:\d{2}:\d{2}|-)\s*(.*?)\s*$/i',
                $line,
                $m
            )) {
                continue;
            }

            $cause = trim($m[5]);
            $rows[(int) $m[1]] = [
                'ont_id' => (int) $m[1],
                'run_state' => strtolower($m[2]),
                // ONT yang tercantum pada tabel summary adalah ONT terdaftar/terkonfigurasi.
                'control_flag' => 'active',
                'last_up_time' => $m[3] === '-' ? null : $m[3],
                'last_down_time' => $m[4] === '-' ? null : $m[4],
                'last_down_cause' => $cause === '-' || $cause === '' ? null : $cause,
            ];
        }

        foreach (explode("\n", $out) as $line) {
            if (! preg_match(
                '/^\s*(\d+)\s+([0-9A-Fa-f]{16}|-)\s+(\S+)\s+(-|\d+)\s+(-|-?\d+(?:\.\d+)?)\s*\/\s*(-|-?\d+(?:\.\d+)?)\s*(.*?)\s*$/',
                $line,
                $m
            )) {
                continue;
            }

            $id = (int) $m[1];
            if (! isset($rows[$id])) {
                continue;
            }

            $description = trim($m[7]);
            // Summary dapat mengembalikan "-" untuk identitas yang tidak tersedia.
            // Jangan kirim NULL: pertahankan SN/model/jarak valid dari scrape sebelumnya.
            $identity = [];
            if ($m[2] !== '-') {
                $serial = strtoupper($m[2]);
                $identity['serial_number'] = $serial;
                $vendor = match (true) {
                    str_starts_with($serial, '48575443') => 'HWTC',
                    str_starts_with($serial, '43445443') => 'CDTC',
                    str_starts_with($serial, '54504C47') => 'TPLG',
                    str_starts_with($serial, '5A544547') => 'ZTEG',
                    str_starts_with($serial, '46485454') => 'FHTT',
                    str_starts_with($serial, '414C434C') => 'ALCL',
                    str_starts_with($serial, '4E4F4B49') => 'NOKI',
                    default => null,
                };
                if ($vendor !== null) {
                    $identity['ont_vendor'] = $vendor;
                }
            }
            if ($m[3] !== '-') {
                $identity['ont_model'] = $m[3];
            }
            if ($m[4] !== '-') {
                $identity['distance_m'] = (int) $m[4];
            }
            $rows[$id] = array_merge($rows[$id], $identity);

            // Kolom Rx/Tx power pada summary berformat "Rx/Tx power (dBm)".
            // Tanda "-" berarti belum ada pembacaan; jangan menimpa nilai snapshot sebelumnya.
            $rxPower = $this->cast($m[5], 'float');
            $txPower = $this->cast($m[6], 'float');
            if ($rxPower !== null) {
                $rows[$id]['ont_rx_power_dbm'] = $rxPower;
            }
            if ($txPower !== null) {
                $rows[$id]['ont_tx_power_dbm'] = $txPower;
            }

            if ($description !== '' && $description !== '-') {
                $rows[$id]['description'] = $description;
            }
        }

        return array_values($rows);
    }

    /**
     * Output `display ont version F S P all` (hanya ONT online):
     *   0/ 1/10/  1   HWTC    EG8141H5     V5R021C10S210     -
     *
     * @return array<int,array> ont_id => [ont_vendor, ont_model]
     */
    public function parseOntVersionTable(string $out): array
    {
        $rows = [];
        foreach (explode("\n", $out) as $line) {
            // F/S/P/ONT-ID  Vendor  Model (boleh berspasi tunggal)  SW-version  OUI-version
            if (! preg_match('#^\s*(\d+)\s*/\s*(\d+)\s*/\s*(\d+)\s*/\s*(\d+)\s+(\S+)\s+(.+?)\s{2,}(\S+)\s+(\S+)\s*$#', $line, $m)) {
                continue;
            }
            $rows[(int) $m[4]] = [
                'ont_vendor' => $this->cast($m[5], 'string'),
                'ont_model' => $this->cast($m[6], 'string') ?? 'UNKNOWN',   // "UNKNOWN" = sudah dicek, agar tidak diambil ulang
            ];
        }

        return $rows;
    }

    /** Output `display ont optical-info P ONT` (detail). */
    public function parseOpticalDetail(string $out): array
    {
        $kv = $this->parseKeyValue($out);
        $r = [];
        foreach (self::OPTICAL_MAP as $label => [$field, $type]) {
            if (array_key_exists($label, $kv)) {
                $r[$field] = $this->cast($kv[$label], $type);
            }
        }

        return $r;
    }

    public function parseWanInfo(string $out): array
    {
        $kv = $this->parseKeyValue($out);
        if (! array_key_exists('ipv4 address', $kv)) {
            return [];
        }

        $ip = trim($kv['ipv4 address']);
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $ip === '0.0.0.0') {
            return ['wan_ip_address' => null];
        }

        return ['wan_ip_address' => $ip];
    }

    /** Output `display board F` → [['slot'=>1,'board'=>'H901GPHF','status'=>'Normal'], ...] */
    public function parseBoards(string $out): array
    {
        $rows = [];
        foreach (explode("\n", $out) as $line) {
            if (preg_match('/^\s*(\d+)\s+([A-Za-z0-9]+)\s+([A-Za-z_]+)/', $line, $m)) {
                $rows[] = ['slot' => (int) $m[1], 'board' => $m[2], 'status' => $m[3]];
            }
        }

        return $rows;
    }

    private function cast(string $v, string $type): mixed
    {
        $v = trim($v);
        if ($v === '' || $v === '-') {
            return null;
        }
        if ($type === 'string') {
            return $v;
        }
        if (! preg_match('/-?\d+(?:\.\d+)?/', $v, $m)) {
            return null;
        }

        return $type === 'int' ? (int) $m[0] : (float) $m[0];
    }
}
