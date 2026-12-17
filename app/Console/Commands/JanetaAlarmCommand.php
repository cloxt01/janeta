<?php

namespace App\Console\Commands;

use App\Models\Incident;
use App\Models\Olt;
use App\Models\OltPortDescription;
use App\Models\OntSnapshot;
use App\Services\IncidentRecorder;
use App\Services\IncidentRecoveryNotifier;
use App\Services\TelegramClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class JanetaAlarmCommand extends Command
{
    protected $signature = 'janeta:alarms {--debug : Aktifkan log detail scan OLT}';
    
    protected $description = 'Monitor mass OLT offline incidents from ONT summary';

    public function handle(
        TelegramClient $telegram,
        IncidentRecorder $incidentRecorder,
        IncidentRecoveryNotifier $incidentNotifier
    ): int {
        $chatId = config('janeta.alarm_chat_id');

        $debug = (bool) $this->option('debug') || $this->output->isVerbose();
        $alarmLog = Log::channel('alarms');
        $alarmLog->info('Alarm monitor starting', [
            'debug' => $debug,
            'chat_configured' => (bool) $chatId,
        ]);
        
        if ($debug) {
            config(['janeta.debug_enabled' => true]);
            $logPath = storage_path('logs/olt-'.now()->format('Y-m-d').'.log');
            $this->info("Mode debug aktif. Log detail OLT: {$logPath}");
        }

        if (!$chatId) {
            $this->error('JANETA_ALARM_CHAT_ID belum dikonfigurasi.');
            $alarmLog->error('Alarm monitor berhenti: JANETA_ALARM_CHAT_ID belum dikonfigurasi.');

            return self::FAILURE;
        }

        $threshold = max(
            1,
            (int) config('janeta.alarm_threshold', 8)
        );

        $interval = max(
            10,
            (int) config('janeta.alarm_interval', 60)
        );

        $cacheKey = 'janeta:mass_offline_alert_state';

        $this->info('JANETA Mass Offline Monitor started.');
        $this->info("Threshold: {$threshold} ONTs");
        $this->info("Interval scan: {$interval} seconds");
        $this->info('Log alarm: '.storage_path('logs/alarms.log'));
        $alarmLog->info('Alarm monitor ready', [
            'threshold' => $threshold,
            'interval_seconds' => $interval,
        ]);

        while (true) {
            try {
                // Scan seluruh port GPON yang dikonfigurasi.
                $scanStartedAt = hrtime(true);
                $alarmLog->info('Alarm scan started', [
                    'started_at' => now()->toDateTimeString(),
                ]);
                if ($debug) {
                    $this->line('['.now()->format('H:i:s').'] Memulai scan alarm OLT...');
                }

                // Alarm monitor membaca hasil ont summary yang sudah disimpan scraper.
                // Tidak ada lagi display ont info / SSH detail per ONT dari loop alarm.
                $snapshotMaxAge = max(2, (int) config('janeta.alarm_snapshot_max_age_minutes', 10));
                $freshAfter = now()->subMinutes($snapshotMaxAge);
                $oltNames = Olt::query()->pluck('name', 'id');
                $alarms = [];
                $portScope = [];

                OntSnapshot::query()
                    ->whereNotNull('last_scraped_at')
                    ->where('last_scraped_at', '>=', $freshAfter)
                    ->orderBy('id')
                    ->chunk(1000, function ($snapshots) use (&$alarms, &$portScope, $oltNames): void {
                        foreach ($snapshots as $snapshot) {
                            $oltName = $oltNames->get($snapshot->olt_id);
                            if (! $oltName) {
                                continue;
                            }

                            $position = [
                                'olt_id' => (int) $snapshot->olt_id,
                                'frame' => (int) $snapshot->frame,
                                'slot' => (int) $snapshot->slot,
                                'port' => (int) $snapshot->port,
                            ];
                            $portKey = implode(':', array_values($position));
                            $portScope[$portKey] = $position;

                            $controlFlag = strtolower(trim((string) $snapshot->control_flag));
                            $runState = strtolower(trim((string) $snapshot->run_state));
                            $cause = trim((string) $snapshot->last_down_cause);
                            $causeLower = strtolower($cause);

                            if ($controlFlag !== 'active' || $runState !== 'offline') {
                                continue;
                            }

                            $alarmType = null;
                            if (str_contains($causeLower, 'los') || str_contains($causeLower, 'lob')) {
                                $alarmType = 'LOS';
                            } elseif (str_contains($causeLower, 'dying') && str_contains($causeLower, 'gasp')) {
                                $alarmType = 'DYING-GASP';
                            }

                            $alarmType ??= 'OTHER';

                            $alarms[] = [
                                'olt' => $oltName,
                                'alarmSn' => "{$snapshot->frame}/{$snapshot->slot}/{$snapshot->port}:{$snapshot->ont_id}:{$alarmType}",
                                'dateTime' => $snapshot->last_down_time,
                                'type' => $alarmType,
                                'frame' => (string) $snapshot->frame,
                                'slot' => (string) $snapshot->slot,
                                'port' => (string) $snapshot->port,
                                'ontId' => (string) $snapshot->ont_id,
                                'customerId' => $snapshot->customer_id,
                                'controlFlag' => $controlFlag,
                                'runState' => $runState,
                                'equipmentId' => $snapshot->ont_model ?: '-',
                                'alarmName' => $cause,
                                'lastDownCause' => $cause,
                            ];
                        }
                    });

                $alarmLog->info('Alarm snapshots loaded', [
                    'snapshot_max_age_minutes' => $snapshotMaxAge,
                    'fresh_port_count' => count($portScope),
                    'classified_alarm_count' => count($alarms),
                ]);

                if ($debug) {
                    $duration = round((hrtime(true) - $scanStartedAt) / 1e9, 2);
                    $this->line('['.now()->format('H:i:s')."] Scan alarm selesai dalam {$duration} detik.");
                }

                $this->info(
                    'Total alarm ditemukan: ' . count($alarms)
                );

                /*
                 * JANETA_ALARM_LOS_THRESHOLD khusus untuk LOS/LOB.
                 * DYING-GASP dan OTHER tetap dapat diklasifikasikan untuk
                 * informasi/log, tetapi tidak boleh masuk hitungan threshold,
                 * grouping port, incident mass-LOS, maupun notifikasi LOS.
                 */
                $currentAlarms = array_filter(
                    $alarms,
                    static fn (array $alarm): bool =>
                        strtolower($alarm['controlFlag'] ?? '') === 'active'
                        && strtolower($alarm['runState'] ?? '') === 'offline'
                        && strtoupper($alarm['type'] ?? '') === 'LOS'
                );

                $dyingGaspCount = count(array_filter(
                    $alarms,
                    static fn (array $alarm): bool =>
                        strtoupper($alarm['type'] ?? '') === 'DYING-GASP'
                ));

                $this->info('Total ONT LOS: ' . count($currentAlarms));
                $this->line('Total DYING-GASP (tidak dihitung threshold LOS): ' . $dyingGaspCount);

                // Kelompokkan berdasarkan OLT dan port GPON.
                $grouped = [];

                foreach ($currentAlarms as $alarm) {
                    $key = implode(':', [
                        $alarm['olt'],
                        $alarm['frame'],
                        $alarm['slot'],
                        $alarm['port'],
                    ]);

                    if (!isset($grouped[$key])) {
                        $grouped[$key] = [
                            'olt' => $alarm['olt'],
                            'frame' => $alarm['frame'],
                            'slot' => $alarm['slot'],
                            'port' => $alarm['port'],
                            'onts' => [],
                        ];
                    }

                    // Hindari ONT yang sama dihitung dua kali.
                    $grouped[$key]['onts'][$alarm['ontId']] = $alarm;
                }

                $this->info(
                    'Total port terdampak: ' . count($grouped)
                );
                $alarmLog->info('Alarm scan results', [
                    'alarm_count' => count($alarms),
                    'los_ont_count' => count($currentAlarms),
                    'dying_gasp_ont_count' => $dyingGaspCount,
                    'affected_port_count' => count($grouped),
                    'duration_seconds' => round((hrtime(true) - $scanStartedAt) / 1_000_000_000, 2),
                ]);

                $resolvedIncidents = $incidentRecorder->syncMassOffline(
                    $grouped,
                    $threshold,
                    array_values($portScope)
                );
                $oltIds = Olt::whereIn(
                    'name',
                    collect($grouped)->pluck('olt')->unique()
                )->pluck('id', 'name');
                // Incident header no longer owns the OLT/port coordinates.
                // The coordinates live in incident_ports; join the active header
                // so the dashboard/alarm loop can resolve each affected port.
                $activeIncidents = DB::table('incident_ports as ip')
                    ->join('incidents as i', 'i.id', '=', 'ip.incident_id')
                    ->whereNull('i.resolved_at')
                    ->whereIn('ip.olt_id', $oltIds->values())
                    ->get([
                        'i.id',
                        'ip.olt_id',
                        'ip.frame',
                        'ip.slot',
                        'ip.port',
                    ])
                    ->keyBy(fn (object $incident): string => OltPortDescription::positionKey(
                        $incident->olt_id,
                        $incident->frame,
                        $incident->slot,
                        $incident->port
                    ));
                $alarmLog->info('Active incident records loaded', [
                    'active_count' => $activeIncidents->count(),
                    'resolved_count' => count($resolvedIncidents),
                    'olt_ids' => $oltIds->values()->all(),
                ]);

                $incidentNotifier->sendResolved($resolvedIncidents);
                foreach ($resolvedIncidents as $incident) {
                    $this->info(
                        "Notifikasi pemulihan diproses untuk incident #{$incident['id']}."
                    );
                }

                $positions = collect($grouped)->map(fn (array $group) => [
                    'olt_id' => $oltIds->get($group['olt']),
                    'frame' => $group['frame'],
                    'slot' => $group['slot'],
                    'port' => $group['port'],
                ])->filter(fn (array $position) => $position['olt_id'] !== null);
                $portDescriptions = OltPortDescription::forPositions($positions);

                // Ambil status notifikasi sebelumnya.
                $previous = Cache::get($cacheKey, []);

                if (!is_array($previous)) {
                    $previous = [];
                }

                // Status port yang memenuhi threshold offline saat ini.
                $current = [];

                foreach ($grouped as $key => $group) {
                    $offlineOnts = $group['onts'];

                    $offlineCount = count($offlineOnts);

                    $this->line(
                        "{$key} => Total Offline: {$offlineCount}"
                    );

                    // Belum memenuhi threshold.
                    if ($offlineCount < $threshold) {
                        if ($debug) {
                            $alarmLog->debug('Mass Offline threshold not met', [
                                'olt' => $group['olt'],
                                'frame' => $group['frame'],
                                'slot' => $group['slot'],
                                'port' => $group['port'],
                                'offline_count' => $offlineCount,
                                'threshold' => $threshold,
                            ]);
                        }

                        continue;
                    }

                    // Tandai port sedang mengalami mass offline.
                    $current[$key] = true;

                    // Jangan kirim notifikasi berulang.
                    if (isset($previous[$key])) {
                        $this->line(
                            "Notifikasi dilewati: {$key} "
                            . "(offline masih berlangsung)"
                        );
                        if ($debug) {
                            $alarmLog->debug('Mass Offline notification skipped: already notified', [
                                'olt' => $group['olt'],
                                'frame' => $group['frame'],
                                'slot' => $group['slot'],
                                'port' => $group['port'],
                                'offline_count' => $offlineCount,
                            ]);
                        }

                        continue;
                    }

                    $portCoordinate = implode('/', [
                        $group['frame'],
                        $group['slot'],
                        $group['port'],
                    ]);
                    $oltId = $oltIds->get($group['olt']);
                    $portDescription = $oltId === null
                        ? null
                        : $portDescriptions->get(OltPortDescription::positionKey(
                            $oltId,
                            $group['frame'],
                            $group['slot'],
                            $group['port']
                        ));
                    $positionKey = $oltId === null
                        ? null
                        : OltPortDescription::positionKey(
                            $oltId,
                            $group['frame'],
                            $group['slot'],
                            $group['port']
                        );
                    $incident = $positionKey === null
                        ? null
                        : $activeIncidents->get($positionKey);
                    if ($incident === null && $oltId !== null) {
                        $incident = DB::table('incident_ports as ip')
                            ->join('incidents as i', 'i.id', '=', 'ip.incident_id')
                            ->where('ip.olt_id', $oltId)
                            ->where('ip.frame', $group['frame'])
                            ->where('ip.slot', $group['slot'])
                            ->where('ip.port', $group['port'])
                            ->orderByDesc('i.id')
                            ->first([
                                'i.id',
                                'ip.olt_id',
                                'ip.frame',
                                'ip.slot',
                                'ip.port',
                            ]);
                    }
                    $incidentUrl = $incident ? route('incidents.show', $incident->id) : null;

                    if ($incident === null) {
                        $this->warn("ID incident tidak ditemukan untuk {$group['olt']} {$portCoordinate}.");
                        $alarmLog->warning('Mass Offline alarm has no matching incident record', [
                            'olt' => $group['olt'],
                            'olt_id' => $oltId,
                            'frame' => $group['frame'],
                            'slot' => $group['slot'],
                            'port' => $group['port'],
                            'offline_count' => $offlineCount,
                            'threshold' => $threshold,
                        ]);
                    }

                    // Susun template notifikasi GAMAS khusus LOS.
                    $message =
                        "🚨 *GANGGUAN MASSAL (GAMAS)*\n"
                        . "🔴 *MASS LOS TERDETEKSI*\n\n"
                        . ($incident ? "🆔 Incident: \`#{$incident->id}\`\n" : '')
                        . ($incidentUrl ? "🔎 Detail: {$incidentUrl}\n" : '')
                        . "━━━━━━━━━━━━━━━━━━\n"
                        . "🏢 *INFORMASI GANGGUAN*\n"
                        . "• OLT: \`{$group['olt']}\`\n"
                        . "• Port GPON: \`{$portCoordinate}\`\n"
                        . (filled($portDescription) ? "• Deskripsi: {$portDescription}\n" : '')
                        . "• Waktu notifikasi: " . now()->format('d-m-Y H:i:s') . "\n"
                        . "━━━━━━━━━━━━━━━━━━\n"
                        . "📊 *DAMPAK*\n"
                        . "• Total ONT LOS: *{$offlineCount}*\n"
                        . "• Batas GAMAS: {$threshold} ONT\n"
                        . "• Interval monitoring: {$interval} detik\n\n"
                        . "🔴 *DAFTAR ONT LOS*\n";

                    foreach ($offlineOnts as $ont) {
                        $ontId = $ont['ontId'];
                        $cause = trim((string) ($ont['lastDownCause'] ?? '-'));
                        $downAt = $ont['dateTime'] ?? null;
                        $downAtText = filled($downAt) ? (string) $downAt : '-';

                        $message .=
                            "• ONT \`{$ontId}\`"
                            . " — {$cause}"
                            . " | Down: {$downAtText}\n";
                    }

                    $message .=
                        "\n⚠️ *Indikasi gangguan massal LOS pada port GPON.*\n"
                        . "Mohon dilakukan pengecekan jalur fiber, konektor, splitter, dan perangkat terkait.";

                    // Kirim notifikasi Telegram.
                    $telegram->sendMessage($chatId, $message);
                    $alarmLog->info('Mass Offline notification sent', [
                        'incident_id' => $incident?->id,
                        'olt' => $group['olt'],
                        'olt_id' => $oltId,
                        'frame' => $group['frame'],
                        'slot' => $group['slot'],
                        'port' => $group['port'],
                        'offline_count' => $offlineCount,
                        'threshold' => $threshold,
                        'url' => $incidentUrl,
                    ]);

                    $this->warn(
                        "MASS OFFLINE: {$group['olt']} "
                        . "{$portCoordinate} "
                        . "({$offlineCount} ONTs)"
                    );
                }

                /*
                 * Area GAMAS: agregasi LOS lintas port berdasarkan mapping Billing.
                 * Ini mendeteksi konsentrasi gangguan pada area/sub-area, bukan hanya port tunggal.
                 */
                $areaCacheKey = 'janeta:mass_los_area_alert_state';
                $customerIds = collect($currentAlarms)
                    ->pluck('customerId')
                    ->filter(fn ($id) => is_scalar($id) && trim((string) $id) !== '')
                    ->map(fn ($id) => trim((string) $id))
                    ->unique()
                    ->values();

                try {
                    $billingRows = $customerIds->isEmpty()
                        ? collect()
                        : DB::connection('billing')
                            ->table('tbl_customers as c')
                            ->leftJoin('tbl_area as a', DB::raw('CAST(c.area_id AS UNSIGNED)'), '=', 'a.id')
                            ->leftJoin('tbl_area_sub as s', function ($join): void {
                                $join->on(DB::raw('CAST(c.sub_area_id AS UNSIGNED)'), '=', 's.id')
                                    ->on('s.area_id', '=', 'a.id');
                            })
                            ->whereIn('c.customer_id', $customerIds->all())
                            ->get([
                                'c.customer_id',
                                'c.branch_id',
                                'c.area_id',
                                'c.sub_area_id',
                                'a.area_name',
                                's.sub_area_name',
                            ])
                            ->keyBy(fn (object $row): string => (string) $row->customer_id);
                } catch (\Throwable $billingException) {
                    $billingRows = collect();
                    $alarmLog->warning('Area GAMAS: Billing mapping unavailable; area alert skipped.', [
                        'message' => $billingException->getMessage(),
                    ]);
                }

                $areaGroups = [];
                foreach ($currentAlarms as $alarm) {
                    $customerId = trim((string) ($alarm['customerId'] ?? ''));
                    $billing = $customerId !== '' ? $billingRows->get($customerId) : null;
                    if (! $billing || (int) ($billing->area_id ?? 0) <= 0) {
                        continue;
                    }

                    $areaId = (string) $billing->area_id;
                    $subAreaId = (int) ($billing->sub_area_id ?? 0) > 0
                        ? (string) $billing->sub_area_id
                        : 'unknown';
                    $key = $areaId . ':' . $subAreaId;
                    if (! isset($areaGroups[$key])) {
                        $areaGroups[$key] = [
                            'area_id' => $areaId,
                            'area_name' => $billing->area_name ?: "Area #{$areaId}",
                            'sub_area_id' => $subAreaId,
                            'sub_area_name' => $billing->sub_area_name ?: 'Sub-area belum terpetakan',
                            'branches' => [],
                            'onts' => [],
                            'ports' => [],
                        ];
                    }

                    $ontKey = implode(':', [
                        $alarm['olt'],
                        $alarm['frame'],
                        $alarm['slot'],
                        $alarm['port'],
                        $alarm['ontId'],
                    ]);
                    $areaGroups[$key]['onts'][$ontKey] = $alarm;
                    $areaGroups[$key]['ports'][$alarm['olt'] . ':' . $alarm['frame'] . '/' . $alarm['slot'] . '/' . $alarm['port']] = [
                        'olt' => $alarm['olt'],
                        'coordinate' => $alarm['frame'] . '/' . $alarm['slot'] . '/' . $alarm['port'],
                    ];
                    if (filled($billing->branch_id)) {
                        $areaGroups[$key]['branches'][(string) $billing->branch_id] = true;
                    }
                }

                $previousAreas = Cache::get($areaCacheKey, []);
                if (! is_array($previousAreas)) {
                    $previousAreas = [];
                }
                $currentAreas = [];

                foreach ($areaGroups as $areaKey => $area) {
                    $areaOntCount = count($area['onts']);
                    if ($areaOntCount < $threshold) {
                        continue;
                    }

                    $currentAreas[$areaKey] = true;
                    if (isset($previousAreas[$areaKey])) {
                        continue;
                    }

                    $portLines = collect($area['ports'])->values()
                        ->map(fn (array $port): string => '• ' . $port['olt'] . ' / ' . $port['coordinate'])
                        ->implode("\n");
                    $branchCount = count($area['branches']);
                    $subAreaLabel = $area['sub_area_id'] === 'unknown'
                        ? $area['sub_area_name']
                        : $area['sub_area_name'] . ' (#' . $area['sub_area_id'] . ')';

                    $areaMessage =
                        "🚨 *INDIKASI GAMAS AREA — MASS LOS*\n\n"
                        . "📍 *AREA TERDAMPAK*\n"
                        . "• Area: *{$area['area_name']}* (#{$area['area_id']})\n"
                        . "• Sub-area/Cluster: *{$subAreaLabel}*\n"
                        . "• Branch terdampak: {$branchCount}\n\n"
                        . "📊 *RINGKASAN DAMPAK*\n"
                        . "• Total pelanggan ONT LOS: *{$areaOntCount}*\n"
                        . "• Ambang deteksi: {$threshold} ONT\n"
                        . "• Jumlah port terdampak: " . count($area['ports']) . "\n\n"
                        . "🔌 *PORT TERDAMPAK*\n"
                        . ($portLines !== '' ? $portLines : '• Tidak tersedia')
                        . "\n\n⚠️ *Indikasi konsentrasi LOS pada area/cluster yang sama.*"
                        . "\nPeriksa jalur distribusi, feeder, splitter, dan ODP terkait.";

                    $telegram->sendMessage($chatId, $areaMessage);
                    $alarmLog->info('Area GAMAS notification sent', [
                        'area_id' => $area['area_id'],
                        'sub_area_id' => $area['sub_area_id'],
                        'los_ont_count' => $areaOntCount,
                        'affected_port_count' => count($area['ports']),
                    ]);
                }

                Cache::put($areaCacheKey, $currentAreas, now()->addDays(7));

                /*
                 * Reset status port yang tidak lagi memenuhi
                 * threshold agar notifikasi baru bisa dikirim
                 * jika terjadi gangguan berikutnya.
                 */
                Cache::put(
                    $cacheKey,
                    $current,
                    now()->addDays(7)
                );

                $this->info('Monitoring selesai.');
                $alarmLog->info('Alarm monitoring cycle completed');

            } catch (\Throwable $e) {
                report($e);
                $alarmLog->error('Alarm monitoring cycle failed', [
                    'message' => $e->getMessage(),
                    'exception' => $e,
                ]);

                $this->error(
                    'Monitoring error: ' . $e->getMessage()
                );
            }

            $this->info(
                "Menunggu {$interval} detik sebelum scan berikutnya..."
            );
            $alarmLog->debug('Waiting before next alarm scan', [
                'interval_seconds' => $interval,
            ]);

            sleep($interval);
        }

        return self::SUCCESS;
    }
}
