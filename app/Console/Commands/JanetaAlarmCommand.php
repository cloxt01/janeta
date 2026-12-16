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
                $activeIncidents = Incident::query()
                    ->whereNull('resolved_at')
                    ->whereIn('olt_id', $oltIds->values())
                    ->get(['id', 'olt_id', 'frame', 'slot', 'port'])
                    ->keyBy(fn (Incident $incident): string => OltPortDescription::positionKey(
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
                        $incident = Incident::query()
                            ->where('olt_id', $oltId)
                            ->where('frame', $group['frame'])
                            ->where('slot', $group['slot'])
                            ->where('port', $group['port'])
                            ->orderByDesc('id')
                            ->first(['id', 'olt_id', 'frame', 'slot', 'port']);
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
