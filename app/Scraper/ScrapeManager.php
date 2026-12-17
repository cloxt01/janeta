<?php

namespace App\Scraper;

use App\Events\NetworkScrapingProgress;
use App\Models\ApiClient;
use App\Models\Olt;
use App\Models\OntSnapshot;
use App\Models\ScrapeRun;
use App\Scraper\Cli\CliSessionFactory;
use App\Scraper\Contracts\CliSession;
use App\Scraper\Contracts\OltScraper;
use App\Scraper\Exceptions\OltBusyException;
use App\Scraper\Exceptions\OltInactiveException;
use App\Scraper\Exceptions\ScraperException;
use App\Services\NetworkPortChangePublisher;
use App\Services\PortSnapshotRecorder;
use App\Services\OltPortCoverageSyncService;
use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Orkestrasi scraping SINKRON (bypass Laravel queue):
 * lock per-OLT -> buka sesi CLI -> scrape -> simpan/arsipkan bulk -> catat scrape_runs.
 */
final class ScrapeManager
{
    public function __construct(
        private CliSessionFactory $sessions,
        private PortSnapshotRecorder $portSnapshots,
        private NetworkPortChangePublisher $networkPortPublisher,
        private OltPortCoverageSyncService $portCoverage
    ) {}

    public function findBySerial(Olt $olt, string $serial, array $opts = [], ?bool $save = null, ?ApiClient $client = null): array
    {
        [$res, $meta] = $this->execute($olt, 'single_sn', $serial, $client, $save, $opts,
            fn (OltScraper $s, CliSession $c, array $executionOpts) => [
                'onts' => [$s->findBySerial($c, $serial, $executionOpts)],
            ]);

        return ['data' => $res['onts'][0], 'meta' => $meta];
    }

    public function getOnt(Olt $olt, int $f, int $s, int $p, int $id, array $opts = [], ?bool $save = null, ?ApiClient $client = null): array
    {
        [$res, $meta] = $this->execute($olt, 'single_fsp', "{$f}-{$s}-{$p}-{$id}", $client, $save, $opts,
            fn (OltScraper $sc, CliSession $c, array $executionOpts) => [
                'onts' => [$sc->getOnt($c, $f, $s, $p, $id, $executionOpts)],
            ]);

        return ['data' => $res['onts'][0], 'meta' => $meta];
    }

    public function bulk(
        Olt $olt,
        array $opts = [],
        ?bool $save = null,
        ?ApiClient $client = null,
        ?callable $progress = null,
        bool $allowConcurrent = false
    ): array {
        $opts['ports'] ??= [];
        $target = $opts['ports'] ? implode(',', $opts['ports']) : 'auto';

        // Checkpoint: scraper menyimpan hasil per port begitu selesai, jadi run yang
        // terputus (timeout/koneksi) tidak kehilangan semua data dan bisa dilanjutkan (--smart).
        $save ??= (bool) config('scraper.save_by_default');
        if (($opts['detail'] ?? false) === 'smart') {
            $opts['detail_known'] = OntSnapshot::where('olt_id', $olt->id)
                ->whereNotNull('description') // description hanya disimpan dari hasil mode detail
                ->get(['frame', 'slot', 'port', 'ont_id', 'run_state'])
                ->mapWithKeys(fn ($o) => ["{$o->frame}/{$o->slot}/{$o->port}/{$o->ont_id}" => $o->run_state])
                ->all();
        }
        if (($opts['model'] ?? false) && ! ($opts['refresh_model'] ?? false)) {
            // ONT yang sudah punya model tidak diambil ulang (kecuali --refresh-model).
            $opts['model_known'] = OntSnapshot::where('olt_id', $olt->id)
                ->whereNotNull('ont_model')
                ->get(['frame', 'slot', 'port', 'ont_id'])
                ->mapWithKeys(fn ($o) => ["{$o->frame}/{$o->slot}/{$o->port}/{$o->ont_id}" => true])
                ->all();
        }
         [$res, $meta] = $this->execute($olt, 'bulk', $target, $client, $save, $opts,
            fn (OltScraper $sc, CliSession $c, array $executionOpts) => $sc->scrapeAll($c, $executionOpts, $progress),
            $allowConcurrent);

        return [
            'data' => [
                'onts' => $res['onts'],
                'errors' => $res['errors'],
                'ports_scanned' => count($res['scanned_ports']),
            ],
            'meta' => $meta,
        ];
    }

    /**
     * Refresh only the status table for ports with active incidents.
     * This may run alongside a full scrape, but still reserves an SSH session slot.
     */
    public function scrapeIncidentPorts(Olt $olt, array $ports, ?callable $progress = null): array
    {
        return $this->bulk($olt, [
            'ports' => $ports,
             'detail' => false,
            'model' => false,
            'initialize' => true,
        ], true, null, $progress, true);
    }

    public function testConnection(Olt $olt, ?ApiClient $client = null): array
    {
        [$res, $meta] = $this->execute($olt, 'test', null, $client, false, [],
            fn (OltScraper $sc, CliSession $c, array $executionOpts) => ['onts' => [], 'info' => $sc->info($c)]);

        return ['data' => ['connected' => true] + $res['info'], 'meta' => $meta];
    }

    // ------------------------------------------------------------------

    private function execute(
        Olt $olt,
        string $type,
        ?string $target,
        ?ApiClient $client,
        ?bool $save,
        array $opts,
        Closure $work,
        bool $allowConcurrent = false
    ): array {
        if (! $olt->is_active) {
            throw new OltInactiveException("OLT {$olt->name} dinonaktifkan.");
        }
        $save ??= (bool) config('scraper.save_by_default');
        // CLI/artisan (cron, manual): tanpa batas waktu PHP. HTTP: ikut config.
        @set_time_limit(PHP_SAPI === 'cli' ? 0 : (int) config('scraper.max_execution_seconds'));

        $lock = null;
        if (! $allowConcurrent) {
            $lock = Cache::lock("scraper:olt:{$olt->id}", (int) config('scraper.lock.ttl_seconds'));
            try {
                $lock->block((int) config('scraper.lock.wait_seconds'));
            } catch (LockTimeoutException) {
                $e = new OltBusyException("OLT {$olt->name} sedang digunakan proses scraping lain. Coba lagi sebentar.");
                $e->retryAfter = 15;
                throw $e;
            }
        }

        $t0 = hrtime(true);
        $run = null;
        $cli = null;
        $sessionLock = null;

        try {
            $sessionLock = $this->acquireSshSlot($olt);
            $run = ScrapeRun::create([
                'uuid' => (string) Str::uuid(), 'olt_id' => $olt->id, 'api_client_id' => $client?->id,
                'type' => $type, 'target' => $target, 'status' => 'running', 'started_at' => now(),
            ]);

            $scraper = $this->scraperFor($olt);
            $cli = $this->sessions->make($olt);
            $cli->open();
            if ($opts['initialize'] ?? true) {
                $scraper->initialize($cli);
            }

            if ($save && $type === 'bulk') {
                $runUuid = $run->uuid;
                $opts['checkpoint'] = function (array $onts, string $position) use ($olt, $runUuid): void {
                    $this->persist($olt, $onts);
                    $this->portSnapshots->recordPort($olt, $runUuid, $position, $onts);

                    // Refresh geographic coverage as soon as this port has been
                    // successfully persisted. A later OLT/SSH failure must not leave
                    // already completed ports without their coverage snapshot.
                    if (preg_match('#^(\\d+)/(\\d+)/(\\d+)$#', $position, $matches)) {
                        try {
                            $this->portCoverage->syncScannedPorts($olt, [[
                                (int) $matches[1],
                                (int) $matches[2],
                                (int) $matches[3],
                            ]]);
                        } catch (Throwable $coverageException) {
                            Log::warning('[JANETA] Per-port coverage checkpoint failed', [
                                'olt_id' => $olt->id,
                                'run_id' => $runUuid,
                                'port' => $position,
                                'error' => Str::limit($coverageException->getMessage(), 500),
                            ]);
                        }
                    }
                };
            }

            if ($type === 'bulk') {
                $opts['network_progress'] = function (array $progress) use ($olt, $run): void {
                    NetworkScrapingProgress::dispatch([
                        'run_id' => $run->uuid,
                        'olt' => ['id' => $olt->id, 'name' => $olt->name],
                        ...$progress,
                        'updated_at' => now()->toISOString(),
                    ]);
                };
            }

            $res = $work($scraper, $cli, $opts) + ['errors' => [], 'scanned_ports' => [], 'info' => []];

            $archivedSnapshots = 0;
            $coveragePortsSynced = 0;
            $coverageSyncError = null;

            if ($save && $type === 'bulk') {
                if ($res['onts']) {
                    $this->persist($olt, $res['onts']);
                }

                // Reconcile only ports that the scraper confirms were scanned successfully.
                // A failed/unscanned port is never used as evidence that its ONTs disappeared.
                if ($res['scanned_ports'] && ! ($opts['defer_reconcile'] ?? false)) {
                    $archivedSnapshots = $this->reconcileSnapshots($olt, $run->uuid, $res['scanned_ports'], $run->started_at);
                }
            }

            if ($save && $type === 'bulk') {
                $this->portSnapshots->recordScan(
                    $olt,
                    $run->uuid,
                    $res['scanned_ports'],
                    $res['onts'],
                    $target === 'auto' && $res['errors'] === []
                );
            }

            // Refresh geographic coverage only after successful ports have been reconciled,
            // so ONTs removed from a scanned port are not counted in its new coverage.
            // RADIUS is a read-only enrichment source; its outage must not fail OLT scraping.
            if (
                $save
                && $type === 'bulk'
                && $res['scanned_ports']
                && ! ($opts['defer_reconcile'] ?? false)
            ) {
                try {
                    $coveragePortsSynced = $this->portCoverage->syncScannedPorts(
                        $olt,
                        $res['scanned_ports'],
                        $target === 'auto' && $res['errors'] === []
                    );
                } catch (Throwable $coverageException) {
                    $coverageSyncError = Str::limit($coverageException->getMessage(), 500);
                    Log::warning('[JANETA] OLT port coverage sync failed', [
                        'olt_id' => $olt->id,
                        'run_id' => $run->uuid,
                        'error' => $coverageSyncError,
                    ]);
                }
            }

            // Flush the remaining changed-port batch at the end of this scrape run.
            $this->networkPortPublisher->flush($run->uuid);

            $ms = (int) ((hrtime(true) - $t0) / 1e6);
            $run->update([
                'status' => $res['errors'] ? 'partial' : 'success',
                'total_onts' => count($res['onts']), 'saved' => $save && ($type === 'bulk' ? (bool) $res['scanned_ports'] : (bool) $res['onts']),
                'finished_at' => now(), 'duration_ms' => $ms,
                'meta' => [
                    'errors' => $res['errors'],
                    'ports_scanned' => count($res['scanned_ports']),
                    'archived_snapshots' => $archivedSnapshots,
                    'coverage_ports_synced' => $coveragePortsSynced,
                    'coverage_sync_error' => $coverageSyncError,
                    'scanned_ports' => $res['scanned_ports'],
                    'started_at' => $run->started_at?->toDateTimeString(),
                ],
            ]);

            $res['onts'] = array_map(fn ($o) => $this->present($o, (bool) ($opts['raw'] ?? false)), $res['onts']);

            return [$res, [
                'run_id' => $run->uuid,
                'olt' => ['id' => $olt->id, 'name' => $olt->name, 'host' => $olt->host],
                'saved' => $run->saved, 'total' => count($res['onts']),
                'error_count' => count($res['errors']), 'duration_ms' => $ms,
                'archived_snapshots' => $archivedSnapshots,
                'coverage_ports_synced' => $coveragePortsSynced,
                'coverage_sync_error' => $coverageSyncError,
                'scanned_ports' => $res['scanned_ports'],
                'started_at' => $run->started_at?->toDateTimeString(),
            ]];
        } catch (Throwable $e) {
            if ($run) {
                NetworkScrapingProgress::dispatch([
                    'run_id' => $run->uuid,
                    'olt' => ['id' => $olt->id, 'name' => $olt->name],
                    'status' => 'failed',
                    'stage' => 'failed',
                    'message' => Str::limit($e->getMessage(), 300),
                    'updated_at' => now()->toISOString(),
                ]);
                // Do not lose already persisted port changes if a later scrape step fails.
                $this->networkPortPublisher->flush($run->uuid);
                $run->update([
                    'status' => 'failed', 'error' => Str::limit($e->getMessage(), 1000),
                    'finished_at' => now(), 'duration_ms' => (int) ((hrtime(true) - $t0) / 1e6),
                ]);
            }
            throw $e;
        } finally {
            $cli?->close();
            $sessionLock?->release();
            $lock?->release();
        }
    }

    private function acquireSshSlot(Olt $olt): Lock
    {
        $max = max(1, (int) config('janeta.ssh_max_sessions', 3));
        $wait = max(0, (int) config('scraper.lock.wait_seconds'));
        $deadline = microtime(true) + $wait;

        do {
            for ($slot = 1; $slot <= $max; $slot++) {
                $lock = Cache::lock(
                    "olt-ssh:{$olt->id}:slot:{$slot}",
                    (int) config('scraper.lock.ttl_seconds')
                );

                if ($lock->get()) {
                    return $lock;
                }
            }

            if (microtime(true) < $deadline) {
                usleep(300_000);
            }
        } while (microtime(true) < $deadline);

        $exception = new OltBusyException("Semua sesi SSH OLT {$olt->name} sedang dipakai.");
        $exception->retryAfter = 15;
        throw $exception;
    }

    private function scraperFor(Olt $olt): OltScraper
    {
        $driver = (string) config('scraper.driver', 'huawei');
        $class = config("scraper.drivers.{$driver}");
        if (! $class) {
            throw new ScraperException("Driver scraper '{$driver}' belum dikonfigurasi.");
        }

        return app($class);
    }

    /**
     * Upsert snapshot. Tiap baris hanya meng-update kolom yang benar-benar dibawanya, jadi data
     * dari fase lain (detail, model, optik) tidak tertimpa NULL ketika baris itu hanya dari tabel port.
     * Baris dikelompokkan per kumpulan kolom karena upsert massal butuh struktur kolom yang sama.
     */
    private function persist(Olt $olt, array $onts): void
    {
        if (empty($onts)) {
            return;
        }

        $uniqueBy = ['serial_number'];
        $timestamp = now();

        // Kolom turunan/tambahan ditulis eksplisit di sini, jadi tidak perlu diubah di SCRAPE_COLUMNS.
        $extra = ['customer_id', 'customer_name', 'ont_vendor', 'ont_model', 'ont_dual_band'];

        // Position fields are required by the table and must be included in every insert.
        // They are intentionally not part of SCRAPE_COLUMNS because that list contains
        // optional attributes returned by the Huawei summary/detail parser.
        $positionColumns = ['olt_id', 'frame', 'slot', 'port', 'ont_id'];

        $allowed = array_flip(array_values(array_unique(array_merge(
            $uniqueBy,
            $positionColumns,
            OntSnapshot::SCRAPE_COLUMNS,
            $extra,
            ['last_scraped_at']
        ))));

        // Selalu ada di tabel port pada tiap scan (nilai kosong memang berarti kosong di OLT).
        // SN hanya di-update jika summary benar-benar memberikan nilainya; jangan NULL-kan SN lama.
        $always = ['control_flag', 'run_state'];

        foreach (array_chunk($onts, 200) as $chunk) {
            $groups = [];   // signature kolom => baris
            $downtimeRows = [];
            $serials = array_values(array_filter(array_map(
                fn ($row) => strtoupper(trim((string) ($row['serial_number'] ?? ''))),
                $chunk
            )));
            $previousStates = OntSnapshot::query()
                ->whereIn('serial_number', $serials)
                ->pluck('run_state', 'serial_number');

            foreach ($chunk as $ont) {
                foreach (['frame', 'slot', 'port', 'ont_id', 'serial_number'] as $field) {
                    if (! array_key_exists($field, $ont) || $ont[$field] === null) {
                        throw new \RuntimeException(
                            "Field {$field} tidak ditemukan untuk ONT ".($ont['serial_number'] ?? 'UNKNOWN')
                        );
                    }
                }

                $ont['serial_number'] = strtoupper(trim((string) $ont['serial_number']));
                if ($ont['serial_number'] === '') {
                    throw new \RuntimeException('Serial number kosong; snapshot tidak dapat diidentifikasi secara global.');
                }

                // Resolve vendor/model dari data summary juga; tidak bergantung pada fase detail/model.
                // Metadata ini ikut upsert agar snapshot existing selalu mendapat nilai terbaru.
                $this->enrichOntMetadata($ont);

                // Normalize customer fields from both snake_case and camelCase scraper payloads.
                // Summary/detail drivers may expose customerId/customerName; dropping those aliases
                // here would leave customer_id NULL and make port coverage impossible to enrich.
                if (! array_key_exists('customer_id', $ont) && array_key_exists('customerId', $ont)) {
                    $ont['customer_id'] = $ont['customerId'];
                }
                if (! array_key_exists('customer_name', $ont) && array_key_exists('customerName', $ont)) {
                    $ont['customer_name'] = $ont['customerName'];
                }

                // Description remains a fallback only. Never overwrite a known customer ID/name
                // with NULL just because a summary row has an empty or non-standard description.
                if (array_key_exists('description', $ont)) {
                    [$descriptionCustomerId, $descriptionCustomerName] = $this->splitDescription($ont['description']);
                    if (! filled($ont['customer_id'] ?? null) && $descriptionCustomerId !== null) {
                        $ont['customer_id'] = $descriptionCustomerId;
                    }
                    if (! filled($ont['customer_name'] ?? null) && $descriptionCustomerName !== null) {
                        $ont['customer_name'] = $descriptionCustomerName;
                    }
                }

                unset($ont['customerId'], $ont['customerName']);

                // History uses exactly the successful summary/detail row persisted to ont_snapshots.
                // Checkpoint retries are safe because CustomerDowntimeRecorder deduplicates open outages.
                if (isset($ont['run_state'])) {
                    $downtimeRows[] = [$ont, $previousStates->get($ont['serial_number'])];
                }

                $values = [];
                foreach ($ont as $col => $val) {
                    if (isset($allowed[$col])) {
                        $values[$col] = is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : $val;
                    }
                }
                foreach ($always as $col) {
                    if (isset($allowed[$col]) && ! array_key_exists($col, $values)) {
                        $values[$col] = null;
                    }
                }

                $values['olt_id'] = $olt->id;
                $values['last_scraped_at'] = $timestamp;

                ksort($values);
                $groups[implode('|', array_keys($values))][] = $values;
            }

            OntSnapshot::query()->getConnection()->transaction(function () use ($groups, $uniqueBy) {
                foreach ($groups as $rows) {
                    $columns = array_keys($rows[0]);
                    $updateColumns = array_values(array_diff($columns, $uniqueBy));

                    OntSnapshot::upsert($rows, $uniqueBy, $updateColumns);
                }
            });

            // Record only after the snapshot batch has been persisted successfully.
            $downtimeRecorder = app(\App\Services\CustomerDowntimeRecorder::class);
            foreach ($downtimeRows as [$ont, $previousState]) {
                $downtimeRecorder->record($olt, $ont, $previousState);
            }

            unset($groups, $chunk, $downtimeRows);
        }
    }


    /**
     * Resolve catalog metadata for every summary/detail row before snapshot upsert.
     * Vendor codes are derived from Huawei serial OUIs when the version phase is disabled.
     * Existing HrisOnt dual_band values remain authoritative and are never overwritten here.
     */
    private function enrichOntMetadata(array &$ont): void
    {
        $brandNames = [
            'HWTC' => 'Huawei',
            'CDTC' => 'C-Data',
            'TPLG' => 'TP-Link',
            'ZTEG' => 'ZTE',
            'FHTT' => 'FiberHome',
            'ALCL' => 'Alcatel-Lucent',
            'NOKI' => 'Nokia',
            'BDCM' => 'Broadcom',
        ];

        $vendorCode = strtoupper(trim((string) ($ont['ont_vendor'] ?? '')));
        if ($vendorCode === '' || $vendorCode === '-') {
            $serial = strtoupper(preg_replace('/[^A-F0-9]/', '', (string) ($ont['serial_number'] ?? '')));
            $vendorCode = match (true) {
                str_starts_with($serial, '48575443') => 'HWTC',
                str_starts_with($serial, '43445443') => 'CDTC',
                str_starts_with($serial, '54504C47') => 'TPLG',
                str_starts_with($serial, '5A544547') => 'ZTEG',
                str_starts_with($serial, '46485454') => 'FHTT',
                str_starts_with($serial, '414C434C') => 'ALCL',
                str_starts_with($serial, '4E4F4B49') => 'NOKI',
                default => '',
            };
        }

        if ($vendorCode !== '') {
            // Match by code OR unique brand name. This prevents HWTC/HUAWEI aliases
            // from trying to insert a second row named "Huawei".
            $brandName = $brandNames[$vendorCode] ?? $vendorCode;
            $brand = \App\Models\HrisBrand::query()
                ->where(function ($query) use ($vendorCode, $brandName) {
                    $query->where('code', $vendorCode)->orWhere('name', $brandName);
                })
                ->first();

            if (! $brand) {
                $brand = new \App\Models\HrisBrand;
                $brand->code = $vendorCode;
                $brand->name = $brandName;
                $brand->save();
            }

            // Keep the canonical OUI/vendor code in snapshots (e.g. HWTC).
            $ont['ont_vendor'] = $vendorCode;
        }

        $type = strtoupper(trim((string) ($ont['ont_model'] ?? '')));
        if ($type === '' || $type === 'UNKNOWN' || $type === '-') {
            return;
        }

        $ontType = \App\Models\HrisOnt::query()->where('type', $type)->first();
        if (! $ontType) {
            $brand = isset($brand) ? $brand : null;
            $ontType = \App\Models\HrisOnt::create([
                'type' => $type,
                'brand_id' => $brand?->id,
                'dual_band' => false,
            ]);
        } elseif (isset($brand) && $ontType->brand_id === null) {
            // Fill a missing relation, but preserve manually maintained brand assignments.
            $ontType->forceFill(['brand_id' => $brand->id])->save();
        }

        $ont['ont_dual_band'] = (bool) $ontType->dual_band;
    }

    /**
     * "1JN202212000120-KASTOR" => ['1JN202212000120', 'KASTOR'].
     * ID dikenali jika diawali angka, minimal 6 karakter alfanumerik, lalu "-".
     * Selain itu customer_id = null dan seluruh teks menjadi customer_name.
     *
     * @return array{0:?string,1:?string}
     */
    private function splitDescription(?string $description): array
    {
        $d = trim((string) $description);
        if ($d === '') {
            return [null, null];
        }
        if (preg_match('/^(\d[0-9A-Za-z]{5,})\s*-\s*(.*)$/s', $d, $m)) {
            $name = trim($m[2]);

            return [$m[1], $name !== '' ? $name : null];
        }

        return [null, $d];
    }

    /**
     * Arsipkan ONT yang tidak lagi ditemukan pada port yang sukses discan.
     * Perbandingan menggunakan last_scraped_at agar checkpoint port yang sudah selesai
     * tetap aman jika keseluruhan scrape kemudian mengalami error.
     */
    public function reconcileSnapshots(Olt $olt, string $runId, array $scannedPorts, $startedAt): int
    {
        $archived = 0;

        foreach ($scannedPorts as [$frame, $slot, $port]) {
            OntSnapshot::query()
                ->where('olt_id', $olt->id)
                ->where('frame', $frame)
                ->where('slot', $slot)
                ->where('port', $port)
                ->where(function ($query) use ($startedAt): void {
                    $query->whereNull('last_scraped_at')
                        ->orWhere('last_scraped_at', '<', $startedAt);
                })
                ->orderBy('id')
                ->chunkById(200, function ($snapshots) use ($runId, &$archived): void {
                    DB::transaction(function () use ($snapshots, $runId, &$archived): void {
                        $removedAt = now();
                        $rows = $snapshots->map(function (OntSnapshot $snapshot) use ($runId, $removedAt): array {
                            $attributes = $snapshot->getAttributes();

                            return [
                                'serial_number' => $snapshot->serial_number,
                                'customer_id' => $snapshot->customer_id,
                                'olt_id' => $snapshot->olt_id,
                                'frame' => $snapshot->frame,
                                'slot' => $snapshot->slot,
                                'port' => $snapshot->port,
                                'ont_id' => $snapshot->ont_id,
                                'description' => $snapshot->description,
                                'control_flag' => $snapshot->control_flag,
                                'run_state' => $snapshot->run_state,
                                'last_seen_at' => $snapshot->last_scraped_at ?? $snapshot->updated_at ?? $snapshot->created_at,
                                'removed_at' => $removedAt,
                                'last_run_id' => $runId,
                                'reason' => 'not_found',
                                'snapshot_data' => json_encode($attributes, JSON_UNESCAPED_UNICODE),
                                'created_at' => $removedAt,
                                'updated_at' => $removedAt,
                            ];
                        })->all();

                        if ($rows !== []) {
                            DB::table('ont_snapshot_histories')->insert($rows);
                            OntSnapshot::query()->whereIn('id', $snapshots->pluck('id'))->delete();
                            $archived += count($rows);
                        }
                    });
                });
        }

        return $archived;
    }

    private function present(array $ont, bool $withRaw): array
    {
        $ont['fsp'] = "{$ont['frame']}/{$ont['slot']}/{$ont['port']}";
        $ont['fspo'] = "{$ont['frame']}-{$ont['slot']}-{$ont['port']}-{$ont['ont_id']}";
        if (! $withRaw) {
            unset($ont['raw']);
        }

        return $ont;
    }
}
