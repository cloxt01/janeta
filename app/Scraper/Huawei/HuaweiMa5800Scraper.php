<?php

namespace App\Scraper\Huawei;

use App\Scraper\Contracts\CliSession;
use App\Scraper\Contracts\OltScraper;
use App\Scraper\Exceptions\OntNotFoundException;
use App\Scraper\Exceptions\ScraperException;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

final class HuaweiMa5800Scraper implements OltScraper
{
    /** Mode debug: tampilkan tiap perintah CLI + durasinya. Diaktifkan lewat opts['debug']. */
    private bool $debug = false;

    /** Perintah CLI yang lebih lambat dari ini (ms) selalu ditandai warning. */
    private const SLOW_CMD_MS = 5000;

    /** Berhenti jika sekian perintah berturut-turut gagal (sesi CLI kemungkinan rusak). */
    private const MAX_CONSECUTIVE_FAILURES = 3;

    public function __construct(private HuaweiParser $parser) {}

    public function initialize(CliSession $cli): void
    {
        foreach (config('scraper.huawei.init_commands', []) as $cmd) {
            try {
                $cli->run($cmd);
            } catch (ScraperException) {
                // abaikan: mis. sudah berada di mode config
            }
        }
    }

    public function info(CliSession $cli): array
    {
        $out = $cli->run($this->cmd('version'));
        $kv = $this->parser->parseKeyValue($out);

        return ['output' => implode("\n", array_slice(explode("\n", $out), 0, 15)), 'parsed' => $kv];
    }

    public function findBySerial(CliSession $cli, string $serial, array $opts = []): array
    {
        $this->debug = (bool) ($opts['debug'] ?? false);

        $out = $this->exec($cli, $this->cmd('ont_by_sn', ['sn' => $serial]));
        $ont = $this->parser->parseOntDetail($out);

        if ($this->parser->isFailure($out) || ! isset($ont['frame'], $ont['ont_id'])) {
            throw new OntNotFoundException("ONT dengan SN {$serial} tidak ditemukan di OLT ini.");
        }
        $ont['serial_number'] ??= $serial;

        if ($opts['optical'] ?? true) {
            $this->attachOptical($cli, $ont);
        }
        if ($opts['wan'] ?? config('scraper.huawei.collect_wan', true)) {
            $this->attachWan($cli, $ont);
        }

        return $ont;
    }

    public function getOnt(CliSession $cli, int $frame, int $slot, int $port, int $ontId, array $opts = []): array
    {
        $this->debug = (bool) ($opts['debug'] ?? false);

        $out = $this->exec($cli, $this->cmd('ont_detail', ['f' => $frame, 's' => $slot, 'p' => $port, 'ont' => $ontId]));
        $ont = $this->parser->parseOntDetail($out);

        if ($this->parser->isFailure($out) || ! isset($ont['serial_number'])) {
            throw new OntNotFoundException("ONT {$frame}/{$slot}/{$port} ID {$ontId} tidak ditemukan.");
        }
        $ont = ['frame' => $frame, 'slot' => $slot, 'port' => $port, 'ont_id' => $ontId] + $ont;

        if ($opts['optical'] ?? true) {
            $this->attachOptical($cli, $ont);
        }
        if ($opts['wan'] ?? config('scraper.huawei.collect_wan', true)) {
            $this->attachWan($cli, $ont);
        }

        return $ont;
    }

    /**
     * Fase:
     *   1. Discovery port
     *   2. Scan tabel ONT per port
     *   3. Detail per-ONT (opsional / smart)
     *   4. Data optik per slot (opsional)
     *
     * $progress menerima (string $pesan, string $level) dengan level:
     * phase | info | debug | warn | error
     */
    public function scrapeAll(CliSession $cli, array $opts = [], ?callable $progress = null): array
    {
        $this->debug = (bool) ($opts['debug'] ?? false);
        $runStart = hrtime(true);
        $phaseMs = [];

        $wantOptical = $opts['optical'] ?? true;
        $summaryOpticalAvailable = true;
        $summaryOpticalSeen = false;
        $wantWan = $opts['wan'] ?? config('scraper.huawei.collect_wan', true);
        $wantDetail = $opts['detail'] ?? false;
        $smart = $wantDetail === 'smart';
        $known = $opts['detail_known'] ?? [];
        $checkpoint = $opts['checkpoint'] ?? null;   // fn(array $onts): void, disediakan ScrapeManager
        $wantModel = (bool) ($opts['model'] ?? false);
        $modelKnown = $opts['model_known'] ?? [];   // "f/s/p/id" => true (sudah punya model)

        $groups = [];   // "f/s/p" => ['f','s','p','onts'=>[ont_id=>row]]
        $errors = [];
        $scanned = [];

        $this->say($progress, sprintf(
            'Mode: detail=%s model=%s optical=%s wan=%s debug=%s',
            $smart ? 'smart' : ($wantDetail ? 'ya' : 'tidak'),
            $wantModel ? 'ya' : 'tidak',
            $wantOptical ? 'ya' : 'tidak',
            $wantWan ? 'ya' : 'tidak',
            $this->debug ? 'ya' : 'tidak'
        ), 'info');
        if ($smart) {
            $this->say($progress, 'Smart: '.count($known).' ONT sudah punya detail di DB.', 'info');
        }

        // ---------------------------------------------------------------- Fase 1
        $t = hrtime(true);
        $this->say($progress, '[1/5] Menentukan port yang akan di-scan', 'phase');
        $ports = array_map(fn ($p) => $this->parsePort($p), $opts['ports'] ?? []);
        if (! $ports) {
            $ports = $this->discoverPorts($cli, $progress);
        }
        $totalPorts = count($ports);
        $phaseMs['discovery'] = $this->since($t);
        $this->say($progress, "{$totalPorts} port akan di-scan (".$this->fmtMs($phaseMs['discovery']).')', 'info');

        // ---------------------------------------------------------------- Fase 2
        $t = hrtime(true);
        $this->say($progress, "[2/5] Scan tabel ONT per port ({$totalPorts} port)", 'phase');
        $totalOnts = 0;
        $consecutiveFail = 0;

        foreach ($ports as $i => [$f, $s, $p]) {
            $key = "{$f}/{$s}/{$p}";
            $pos = ($i + 1)."/{$totalPorts}";
            $tp = hrtime(true);

            try {
                $out = $this->exec($cli, $this->cmd('ont_port_all', compact('f', 's', 'p')), $progress);
                $consecutiveFail = 0;
            } catch (Throwable $e) {
                $errors[] = ['port' => $key, 'error' => $e->getMessage()];
                $this->say($progress, "Port {$key} [{$pos}] GAGAL: {$e->getMessage()}", 'error');
                if (++$consecutiveFail >= self::MAX_CONSECUTIVE_FAILURES) {
                    throw new ScraperException(
                        "Dihentikan: {$consecutiveFail} port berturut-turut gagal (terakhir {$key}). Sesi CLI kemungkinan rusak. ".$e->getMessage()
                    );
                }

                continue;
            }

            if (($msg = $this->parser->failureMessage($out)) !== null) {
                if (preg_match('/not exist|no ont|does not|not configured|not support/i', $msg)) {
                    $scanned[] = [$f, $s, $p];            // port kosong/valid
                    $this->checkpoint($checkpoint, [], $key, $progress);
                    $this->say($progress, "Port {$key} [{$pos}]: kosong ({$msg})", 'debug');
                } else {
                    $errors[] = ['port' => $key, 'error' => $msg];
                    $this->say($progress, "Port {$key} [{$pos}]: error OLT: {$msg}", 'warn');
                }

                continue;
            }

            $rows = $this->parser->parseOntSummary($out);
            if ($rows) {
                $summaryOpticalSeen = true;
            }
            foreach ($rows as &$summaryRow) {
                if (! array_key_exists('ont_rx_power_dbm', $summaryRow)
                    || ! array_key_exists('ont_tx_power_dbm', $summaryRow)) {
                    $summaryOpticalAvailable = false;
                } else {
                    $summaryRow['last_optical_at'] = now()->toDateTimeString();
                }
            }
            unset($summaryRow);
            $scanned[] = [$f, $s, $p];
            if (! $rows) {
                $this->say($progress, "Port {$key} [{$pos}]: 0 ONT", 'debug');
                $this->checkpoint($checkpoint, [], $key, $progress);

                continue;                                   // port valid tapi kosong
            }

            $groups[$key] = ['f' => $f, 's' => $s, 'p' => $p, 'onts' => []];
            foreach ($rows as $row) {
                // Koordinat berasal dari port yang sedang di-scrape, bukan dari parser.
                $row = ['frame' => $f, 'slot' => $s, 'port' => $p] + $row;
                $groups[$key]['onts'][$row['ont_id']] = $row;
            }
            $totalOnts += count($rows);

            $online = count(array_filter($rows, fn ($r) => strtolower((string) ($r['run_state'] ?? '')) === 'online'));
            $this->say($progress, sprintf(
                'Port %s [%s]: %d ONT (%d online) %s | total %d',
                $key, $pos, count($rows), $online, $this->fmtMs($this->since($tp)), $totalOnts
            ), 'info');
            $this->checkpoint($checkpoint, $groups[$key]['onts'], $key, $progress);
        }
        $summaryOpticalAvailable = $summaryOpticalAvailable && $summaryOpticalSeen;
        $phaseMs['scan'] = $this->since($t);
        $this->say($progress, "Scan selesai: {$totalOnts} ONT di ".count($groups).' port ('.$this->fmtMs($phaseMs['scan']).')', 'info');

        // ---------------------------------------------------------------- Fase 3
        $t = hrtime(true);
        if ($wantDetail) {
            // Susun daftar kerja dulu supaya total & ETA diketahui sejak awal.
            $todo = [];   // "f/s/p" => [ont_id, ...]
            $skipped = 0;
            foreach ($groups as $key => $g) {
                foreach ($g['onts'] as $id => $row) {
                    if ($smart) {
                        $k = "{$g['f']}/{$g['s']}/{$g['p']}/{$id}";
                        if (isset($known[$k]) && strtolower((string) $known[$k]) === strtolower((string) ($row['run_state'] ?? ''))) {
                            $skipped++;

                            continue;   // sudah punya detail & status tidak berubah
                        }
                    }
                    $todo[$key][] = $id;
                }
            }
            $total = array_sum(array_map('count', $todo));
            $this->say($progress, "[3/5] Detail per-ONT: {$total} perlu diambil".($smart ? ", {$skipped} dilewati (smart)" : ''), 'phase');
            if ($total > 0) {
                if ($checkpoint) {
                    $this->say($progress, 'Checkpoint AKTIF: hasil disimpan per port. Jika terputus, jalankan ulang dengan --smart untuk melanjutkan.', 'info');
                } else {
                    $this->say($progress, 'Checkpoint TIDAK aktif: tidak ada yang disimpan sampai semua fase selesai. Pastikan ScrapeManager.php versi terbaru terpasang dan --no-save tidak dipakai.', 'warn');
                }
            }

            $n = 0;
            $failed = 0;
            $consecutiveFail = 0;
            $lastTick = microtime(true);
            $startDetail = hrtime(true);

            foreach (array_keys($groups) as $key) {
                foreach ($todo[$key] ?? [] as $id) {
                    $g = &$groups[$key];
                    $n++;
                    $tOne = hrtime(true);

                    try {
                        $out = $this->exec($cli, $this->cmd('ont_detail', ['f' => $g['f'], 's' => $g['s'], 'p' => $g['p'], 'ont' => $id]), $progress);
                        $consecutiveFail = 0;

                        if ($this->parser->isFailure($out)) {
                            $failed++;
                            $this->say($progress, "Detail {$key}/{$id}: ditolak OLT: ".($this->parser->failureMessage($out) ?? '?'), 'warn');
                        } else {
                            $detail = $this->parser->parseOntDetail($out);
                            if (! $detail) {
                                $failed++;
                                $this->say($progress, "Detail {$key}/{$id}: output kosong / tidak terparse", 'warn');
                            } else {
                                $g['onts'][$id] = array_merge($g['onts'][$id], array_diff_key(
                                    $detail,
                                    array_flip(['frame', 'slot', 'port', 'ont_id'])
                                ));
                                $this->say($progress, "Detail {$key}/{$id} OK ".$this->fmtMs($this->since($tOne)), 'debug');
                            }
                        }
                    } catch (Throwable $e) {
                        $failed++;
                        $errors[] = ['port' => "{$key}/{$id}", 'error' => 'detail: '.$e->getMessage()];
                        $this->say($progress, "Detail {$key}/{$id} GAGAL: {$e->getMessage()}", 'error');
                        if (++$consecutiveFail >= self::MAX_CONSECUTIVE_FAILURES) {
                            unset($g);
                            $this->checkpoint($checkpoint, $groups[$key]['onts'], $key, $progress);   // selamatkan yang sudah didapat
                            throw new ScraperException(
                                "Dihentikan di detail {$n}/{$total}: {$consecutiveFail} perintah berturut-turut gagal. ".$e->getMessage()
                            );
                        }
                    }
                    unset($g);

                    // Progress berbasis waktu (tiap 5 detik) atau tiap 25 ONT, bukan tiap ONT.
                    if ($n === $total || $n % 25 === 0 || (microtime(true) - $lastTick) >= 5) {
                        $lastTick = microtime(true);
                        $elapsed = $this->since($startDetail) / 1000;               // detik
                        $avg = $elapsed / $n;
                        $eta = (int) round($avg * ($total - $n));
                        $this->say($progress, sprintf(
                            'Detail %d/%d (%d%%) | %s | rata-rata %.2fs/ONT | sisa ~%s | gagal %d',
                            $n, $total, (int) floor($n / $total * 100), $key, $avg, $this->fmtSec($eta), $failed
                        ), 'info');
                    }
                }

                // Port ini selesai -> simpan sekarang.
                $this->checkpoint($checkpoint, $groups[$key]['onts'], $key, $progress);
            }
        } else {
            $this->say($progress, '[3/5] Detail per-ONT: dilewati', 'phase');
        }
        $phaseMs['detail'] = $this->since($t);

        // ---------------------------------------------------------------- Fase 4 (model ONT)
        $t = hrtime(true);
        if ($wantModel) {
            // Satu perintah per port (tabel semua ONT online), hanya untuk port yang masih punya
            // ONT online tanpa model. Model jarang berubah, jadi run berikutnya melewati yang sudah ada.
            $todoModel = [];   // "f/s/p" => [ont_id, ...]
            $knownCount = 0;
            $offlineCount = 0;
            foreach ($groups as $key => $g) {
                foreach ($g['onts'] as $id => $row) {
                    if (isset($modelKnown["{$key}/{$id}"])) {
                        $knownCount++;

                        continue;
                    }
                    if (strtolower((string) ($row['run_state'] ?? '')) !== 'online') {
                        $offlineCount++;   // ONT offline tidak ada di tabel; dicoba lagi di run berikutnya

                        continue;
                    }
                    $todoModel[$key][] = $id;
                }
            }
            $portsTodo = array_keys($todoModel);
            $totalPortsModel = count($portsTodo);
            $totalOntsModel = array_sum(array_map('count', $todoModel));
            $this->say($progress, "[4/5] Model ONT: {$totalOntsModel} ONT di {$totalPortsModel} port perlu diambil, {$knownCount} sudah punya model, {$offlineCount} offline (dilewati)", 'phase');

            $consecutiveFail = 0;
            $filled = 0;
            $missing = 0;
            $startModel = hrtime(true);

            foreach ($portsTodo as $i => $key) {
                $g = $groups[$key];
                $pos = ($i + 1)."/{$totalPortsModel}";
                $tp = hrtime(true);

                try {
                    $out = $this->exec($cli, $this->cmd('ont_version_all', ['f' => $g['f'], 's' => $g['s'], 'p' => $g['p']]), $progress);
                    $consecutiveFail = 0;
                } catch (Throwable $e) {
                    $errors[] = ['port' => $key, 'error' => 'model: '.$e->getMessage()];
                    $this->say($progress, "Model port {$key} [{$pos}] GAGAL: {$e->getMessage()}", 'error');
                    if (++$consecutiveFail >= self::MAX_CONSECUTIVE_FAILURES) {
                        throw new ScraperException(
                            "Dihentikan di model port {$key}: {$consecutiveFail} port berturut-turut gagal. ".$e->getMessage()
                        );
                    }

                    continue;
                }

                if (($msg = $this->parser->failureMessage($out)) !== null) {
                    $this->say($progress, "Model port {$key} [{$pos}]: ditolak OLT: {$msg}", 'warn');

                    continue;
                }

                $map = $this->parser->parseOntVersionTable($out);
                $touched = [];
                foreach ($todoModel[$key] as $id) {
                    if (isset($map[$id])) {
                        $groups[$key]['onts'][$id] = array_merge($groups[$key]['onts'][$id], $map[$id]);
                        $touched[$id] = true;
                        $filled++;
                        $this->say($progress, "Model {$key}/{$id}: {$map[$id]['ont_model']}", 'debug');
                    } else {
                        $missing++;   // online di tabel port tapi tidak ada di tabel versi; dicoba lagi run berikutnya
                        $this->say($progress, "Model {$key}/{$id}: tidak ada di tabel versi", 'debug');
                    }
                }

                $elapsed = $this->since($startModel) / 1000;
                $eta = (int) round(($elapsed / ($i + 1)) * ($totalPortsModel - $i - 1));
                $this->say($progress, sprintf(
                    'Model port %s [%s]: %d/%d ONT terisi (%s) | sisa ~%s',
                    $key, $pos, count($touched), count($todoModel[$key]), $this->fmtMs($this->since($tp)), $this->fmtSec($eta)
                ), 'info');
                if (count($map) === 0) {
                    $this->say($progress, "Model port {$key}: tabel versi kosong / tidak terparse", 'warn');
                }

                // Port ini selesai -> simpan baris yang mendapat model.
                $this->checkpoint($checkpoint, array_intersect_key($groups[$key]['onts'], $touched), $key, $progress);
            }

            $this->say($progress, "Model selesai: {$filled} terisi, {$missing} tidak ditemukan", 'info');
        } else {
            $this->say($progress, '[4/5] Model ONT: dilewati (gunakan --model)', 'phase');
        }
        $phaseMs['model'] = $this->since($t);

        // ---------------------------------------------------------------- Fase 5
        $t = hrtime(true);
        if ($wantOptical && ! $summaryOpticalAvailable) {
            $bySlot = [];
            foreach ($groups as $key => $g) {
                $bySlot["{$g['f']}/{$g['s']}"][] = $key;
            }
            $slotTotal = count($bySlot);
            $this->say($progress, "[5/5] Data optik: {$slotTotal} slot", 'phase');

            $si = 0;
            foreach ($bySlot as $slotKey => $keys) {
                $si++;
                [$f, $s] = array_map('intval', explode('/', $slotKey));
                $ts = hrtime(true);
                try {
                    $this->inGponInterface($cli, $f, $s, function () use ($cli, $keys, &$groups, $progress, $si, $slotTotal) {
                        foreach ($keys as $key) {
                            $tp = hrtime(true);
                            $cnt = $this->collectOptical($cli, $groups[$key], $progress);
                            $this->say($progress, sprintf(
                                'Optical %s [slot %d/%d]: %d ONT online terbaca (%s)',
                                $key, $si, $slotTotal, $cnt, $this->fmtMs($this->since($tp))
                            ), 'info');
                        }
                    }, $progress);
                } catch (Throwable $e) {
                    $errors[] = ['port' => $slotKey, 'error' => 'optical: '.$e->getMessage()];
                    $this->say($progress, "Optical slot {$slotKey} GAGAL: {$e->getMessage()}", 'error');
                }
                foreach ($keys as $key) {
                    $this->checkpoint($checkpoint, $groups[$key]['onts'], $key, $progress);
                }
                $this->say($progress, "Slot {$slotKey} selesai ".$this->fmtMs($this->since($ts)), 'debug');
            }
        } else {
            $this->say($progress, $summaryOpticalAvailable
                ? '[5/5] Data optik: sudah tersedia dari ont summary, perintah optical tambahan dilewati'
                : '[5/5] Data optik: dilewati', 'phase');
        }
        $phaseMs['optical'] = $this->since($t);

        // ---------------------------------------------------------------- Fase 6
        $t = hrtime(true);
        if ($wantWan) {
            $bySlot = [];
            foreach ($groups as $key => $g) {
                $bySlot["{$g['f']}/{$g['s']}"][] = $key;
            }
            $slotTotal = count($bySlot);
            $this->say($progress, "[6/6] IP WAN: {$slotTotal} slot", 'phase');
            $slotIndex = 0;

            foreach ($bySlot as $slotKey => $keys) {
                $slotIndex++;
                [$f, $s] = array_map('intval', explode('/', $slotKey));
                try {
                    $this->inGponInterface($cli, $f, $s, function () use (
                        $cli, $keys, &$groups, &$errors, $checkpoint, $progress, $slotIndex, $slotTotal
                    ): void {
                        foreach ($keys as $key) {
                            $g = &$groups[$key];
                            $found = 0;
                            foreach ($g['onts'] as $id => &$ont) {
                                if (strtolower((string) ($ont['run_state'] ?? '')) !== 'online') {
                                    continue;
                                }
                                try {
                                    $out = $this->exec(
                                        $cli,
                                        $this->cmd('wan_info', ['p' => $g['p'], 'ont' => $id]),
                                        $progress
                                    );
                                    if ($this->parser->isFailure($out)) {
                                        $this->say(
                                            $progress,
                                            "WAN {$key}/{$id}: ".$this->parser->failureMessage($out),
                                            'warn'
                                        );

                                        continue;
                                    }

                                    $wan = $this->parser->parseWanInfo($out);
                                    if ($wan) {
                                        $ont = array_merge($ont, $wan);
                                        $found += filled($wan['wan_ip_address']) ? 1 : 0;
                                    }
                                } catch (Throwable $e) {
                                    $errors[] = ['port' => "{$key}/{$id}", 'error' => 'wan: '.$e->getMessage()];
                                    $this->say($progress, "WAN {$key}/{$id} GAGAL: {$e->getMessage()}", 'warn');
                                }
                            }
                            unset($ont, $g);

                            $this->checkpoint($checkpoint, $groups[$key]['onts'], $key, $progress);
                            $this->say(
                                $progress,
                                "WAN {$key} [slot {$slotIndex}/{$slotTotal}]: {$found} IP terbaca",
                                'info'
                            );
                        }
                    }, $progress);
                } catch (Throwable $e) {
                    $errors[] = ['port' => $slotKey, 'error' => 'wan: '.$e->getMessage()];
                    $this->say($progress, "WAN slot {$slotKey} GAGAL: {$e->getMessage()}", 'error');
                }
            }
        } else {
            $this->say($progress, '[6/6] IP WAN: dilewati', 'phase');
        }
        $phaseMs['wan'] = $this->since($t);

        // ---------------------------------------------------------------- Ringkasan
        $onts = [];
        foreach ($groups as $g) {
            foreach ($g['onts'] as $row) {
                $onts[] = $row;
            }
        }

        $this->say($progress, sprintf(
            'Ringkasan: %d ONT, %d error | discovery %s, scan %s, detail %s, model %s, optical %s, WAN %s | total %s',
            count($onts), count($errors),
            $this->fmtMs($phaseMs['discovery']), $this->fmtMs($phaseMs['scan']),
            $this->fmtMs($phaseMs['detail']), $this->fmtMs($phaseMs['model']), $this->fmtMs($phaseMs['optical']),
            $this->fmtMs($phaseMs['wan']),
            $this->fmtMs($this->since($runStart))
        ), 'phase');

        return ['onts' => $onts, 'errors' => $errors, 'scanned_ports' => $scanned];
    }

    // ------------------------------------------------------------------

    /**
     * Isi data optik semua ONT online pada satu port.
     * Harus dipanggil di dalam mode interface gpon.
     *
     * @return int jumlah ONT yang berhasil mendapat data optik
     */
    private function collectOptical(CliSession $cli, array &$g, ?callable $progress = null): int
    {
        $online = array_keys(array_filter($g['onts'], fn ($o) => strtolower((string) ($o['run_state'] ?? '')) === 'online'));
        if (! $online) {
            return 0;
        }
        $mode = config('scraper.huawei.optical_mode', 'auto');
        $map = [];

        if ($mode !== 'per_ont') {
            $out = $this->exec($cli, $this->cmd('optical_all', ['p' => $g['p']]), $progress);
            if (! $this->parser->isFailure($out)) {
                $map = $this->parser->parseOpticalTable($out, config('scraper.huawei.optical_table_columns'));
            } else {
                $this->say($progress, "optical_all port {$g['p']}: ".$this->parser->failureMessage($out), 'debug');
            }
        }

        $got = 0;
        $perOnt = 0;
        foreach ($online as $id) {
            $data = $map[$id] ?? [];
            if (! $data && $mode !== 'table') {
                $perOnt++;
                $out = $this->exec($cli, $this->cmd('optical_one', ['p' => $g['p'], 'ont' => $id]), $progress);
                $data = $this->parser->isFailure($out) ? [] : $this->parser->parseOpticalDetail($out);
            }
            if ($data) {
                $g['onts'][$id] = array_merge($g['onts'][$id], $data, ['last_optical_at' => now()->toDateTimeString()]);
                $got++;
            } else {
                $this->say($progress, "Optical {$g['f']}/{$g['s']}/{$g['p']}/{$id}: tidak ada data", 'debug');
            }
        }

        if ($perOnt > 0) {
            $this->say($progress, "Optical port {$g['p']}: {$perOnt} ONT harus diambil satu-satu (tabel tidak lengkap)", 'debug');
        }

        return $got;
    }

    private function attachOptical(CliSession $cli, array &$ont): void
    {
        if (strtolower((string) ($ont['run_state'] ?? '')) !== 'online') {
            return; // ONT offline tidak punya data optik
        }
        $this->inGponInterface($cli, $ont['frame'], $ont['slot'], function () use ($cli, &$ont) {
            $out = $this->exec($cli, $this->cmd('optical_one', ['p' => $ont['port'], 'ont' => $ont['ont_id']]));
            if (! $this->parser->isFailure($out)) {
                $data = $this->parser->parseOpticalDetail($out);
                if ($data) {
                    $ont = array_merge($ont, $data, ['last_optical_at' => now()->toDateTimeString()]);
                }
            }
        });
    }

    private function attachWan(CliSession $cli, array &$ont): void
    {
        if (strtolower((string) ($ont['run_state'] ?? '')) !== 'online') {
            return;
        }

        $this->inGponInterface($cli, $ont['frame'], $ont['slot'], function () use ($cli, &$ont): void {
            $out = $this->exec(
                $cli,
                $this->cmd('wan_info', ['p' => $ont['port'], 'ont' => $ont['ont_id']])
            );
            if (! $this->parser->isFailure($out)) {
                $ont = array_merge($ont, $this->parser->parseWanInfo($out));
            }
        });
    }

    private function inGponInterface(CliSession $cli, int $f, int $s, Closure $fn, ?callable $progress = null): void
    {
        $out = $this->exec($cli, $this->cmd('enter_gpon', compact('f', 's')), $progress);
        if (($msg = $this->parser->failureMessage($out)) !== null) {
            throw new ScraperException("Tidak bisa masuk interface gpon {$f}/{$s}: {$msg}");
        }
        try {
            $fn();
        } finally {
            try {
                $cli->run('quit');
            } catch (Throwable $e) {
                $this->say($progress, "quit dari interface gpon {$f}/{$s} gagal: {$e->getMessage()}", 'warn');
            }
        }
    }

    /** @return array<int,array{0:int,1:int,2:int}> */
    private function discoverPorts(CliSession $cli, ?callable $progress = null): array
    {
        $cfg = config('scraper.huawei');
        $ports = [];
        foreach ($cfg['frames'] as $f) {
            $out = $this->exec($cli, $this->cmd('boards', ['f' => $f]), $progress);
            $boards = $this->parser->parseBoards($out);
            $this->say($progress, "Frame {$f}: ".count($boards).' board terbaca', 'debug');

            foreach ($boards as $b) {
                $isGpon = (bool) preg_match($cfg['gpon_board_regex'], $b['board']);
                $isNormal = (bool) preg_match('/normal/i', $b['status']);
                $this->say($progress, sprintf(
                    '  slot %d %s [%s] -> %s',
                    $b['slot'], $b['board'], $b['status'],
                    $isGpon && $isNormal ? 'DIPAKAI' : ($isGpon ? 'GPON tapi status bukan normal (dilewati)' : 'bukan GPON (dilewati)')
                ), 'debug');

                if ($isGpon && $isNormal) {
                    for ($p = 0; $p < (int) $cfg['ports_per_board']; $p++) {
                        $ports[] = [(int) $f, $b['slot'], $p];
                    }
                }
            }
        }
        if (! $ports) {
            throw new ScraperException('Tidak ada board GPON terdeteksi. Kirim parameter "ports" atau sesuaikan scraper.huawei.gpon_board_regex.');
        }

        return $ports;
    }

    /** @return array{0:int,1:int,2:int} */
    private function parsePort(string $p): array
    {
        if (! preg_match('#^(\d+)[/\-:](\d+)[/\-:](\d+)$#', trim($p), $m)) {
            throw new ScraperException("Format port tidak valid: {$p} (gunakan F/S/P, mis. 0/1/0)");
        }

        return [(int) $m[1], (int) $m[2], (int) $m[3]];
    }

    private function cmd(string $key, array $vars = []): string
    {
        $tpl = config("scraper.huawei.commands.{$key}");
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{'.$k.'}'] = (string) $v;   // hanya int / hex SN tervalidasi
        }

        return strtr($tpl, $map);
    }

    // ------------------------------------------------------------------ util

    /** Jalankan perintah CLI sambil mengukur durasi. Perintah lambat selalu diberi peringatan. */
    private function exec(CliSession $cli, string $command, ?callable $progress = null): string
    {
        $t = hrtime(true);
        $out = $cli->run($command);
        $ms = $this->since($t);

        if ($ms >= self::SLOW_CMD_MS) {
            $this->say($progress, "Perintah lambat ({$ms} ms): {$command}", 'warn');
        } else {
            $this->say($progress, sprintf('cmd `%s` %s, %d byte', $command, $this->fmtMs($ms), strlen($out)), 'debug');
        }

        return $out;
    }

    /** Simpan satu port lewat callback checkpoint (jika ada). Kegagalan simpan tidak menghentikan scraping. */
    private function checkpoint(?callable $checkpoint, array $onts, string $key, ?callable $progress): void
    {
        if (! $checkpoint) {
            return;
        }
        try {
            $checkpoint(array_values($onts), $key);
            $this->say($progress, "Port {$key} tersimpan ke DB (".count($onts).' ONT)', 'info');
        } catch (Throwable $e) {
            $this->say($progress, "Checkpoint port {$key} GAGAL: {$e->getMessage()}", 'error');
        }
    }

    /** Kirim pesan ke callback progress dan ke log Laravel. */
    private function say(?callable $progress, string $msg, string $level = 'info'): void
    {
        if ($level === 'debug' && ! $this->debug) {
            return;
        }
        if ($progress) {
            $progress($msg, $level);
        }
        Log::log(match ($level) {
            'warn' => 'warning',
            'error' => 'error',
            'debug' => 'debug',
            default => 'info',
        }, "[scraper.huawei] {$msg}");
    }

    private function since(int|float $t0): int
    {
        return (int) ((hrtime(true) - $t0) / 1e6);
    }

    private function fmtMs(int $ms): string
    {
        return $ms >= 1000 ? sprintf('%.1fs', $ms / 1000) : "{$ms}ms";
    }

    private function fmtSec(int $sec): string
    {
        return sprintf('%02d:%02d', intdiv($sec, 60), $sec % 60);
    }
}
