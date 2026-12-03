<?php

namespace App\Console\Commands;

use App\Models\Incident;
use App\Models\Olt;
use App\Models\OltPortDescription;
use App\Services\IncidentRecorder;
use App\Services\OltService;
use App\Services\TelegramClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class JanetaAlarmCommand extends Command
{
    protected $signature = 'janeta:alarms {--debug : Aktifkan log detail scan OLT}';

    protected $description = 'Monitor mass OLT LOS events';

    public function handle(
        OltService $olt,
        TelegramClient $telegram,
        IncidentRecorder $incidentRecorder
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

        $cacheKey = 'janeta:los_alert_state';

        $this->info('JANETA LOS Monitor started.');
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

                $progress = $debug
                    ? function (string $event, array $context) use ($scanStartedAt, $alarmLog): void {
                        $alarmLog->debug('OLT alarm scan progress', [
                            'event' => $event,
                            ...$context,
                        ]);
                        $elapsedSeconds = (int) ((hrtime(true) - $scanStartedAt) / 1_000_000_000);
                        $elapsed = sprintf(
                            '%02d:%02d',
                            intdiv($elapsedSeconds, 60),
                            $elapsedSeconds % 60
                        );
                        $prefix = sprintf('[%s +%s]', now()->format('H:i:s'), $elapsed);
                        $position = "{$context['frame']}/{$context['slot']}/{$context['port']}";
                        $progress = "[{$context['index']}/{$context['total']}] {$context['olt']} {$position}";

                        if ($event === 'port.started') {
                            $this->line("{$prefix} {$progress}: mulai scan");

                            return;
                        }

                        if ($context['error'] !== null) {
                            $this->warn("{$prefix} {$progress}: gagal - {$context['error']}");

                            return;
                        }

                        $duration = number_format($context['duration_ms'] / 1000, 1);
                        $this->line(
                            "{$prefix} {$progress}: selesai dalam {$duration} dtk, "
                            ."{$context['alarm_count']} LOS"
                        );
                    }
                    : null;

                $alarms = $olt->scanActiveAlarms($progress);

                if ($debug) {
                    $duration = round((hrtime(true) - $scanStartedAt) / 1e9, 2);
                    $this->line('['.now()->format('H:i:s')."] Scan alarm selesai dalam {$duration} detik.");
                }

                $this->info(
                    'Total alarm ditemukan: ' . count($alarms)
                );

                /*
                 * Hanya hitung:
                 * - Control flag: active
                 * - Run state: offline
                 * - Type: LOS
                 *
                 * DYING-GASP dan OTHER otomatis diabaikan.
                 */
                $currentAlarms = array_filter(
                    $alarms,
                    function ($alarm) {
                        return
                            strtolower($alarm['controlFlag'] ?? '') === 'active'
                            && strtolower($alarm['runState'] ?? '') === 'offline'
                            && ($alarm['type'] ?? '') === 'LOS';
                    }
                );

                $this->info(
                    'Total ONT LOS: ' . count($currentAlarms)
                );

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
                    'affected_port_count' => count($grouped),
                    'duration_seconds' => round((hrtime(true) - $scanStartedAt) / 1_000_000_000, 2),
                ]);

                $resolvedIncidents = $incidentRecorder->syncMassLos($grouped, $threshold);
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

                foreach ($resolvedIncidents as $incident) {
                    $oltName = Olt::query()->whereKey($incident['olt_id'])->value('name')
                        ?? sprintf('ID %s', $incident['olt_id']);
                    $portCoordinate = implode('/', [
                        $incident['frame'],
                        $incident['slot'],
                        $incident['port'],
                    ]);
                    $incidentUrl = route('incidents.show', $incident['id']);
                    $message = implode("\n", [
                        '✅ *GANGGUAN SELESAI*',
                        '',
                        "• Incident: `#{$incident['id']}`",
                        "• Detail: {$incidentUrl}",
                        "• OLT: `{$oltName}`",
                        "• Port GPON: `{$portCoordinate}`",
                        "• ONT terdampak: *{$incident['affected_onts']}*",
                        "• Mulai: `{$incident['started_at']}`",
                        "• Selesai: `{$incident['resolved_at']}`",
                    ]);

                    $telegram->sendMessage($chatId, $message);
                    $alarmLog->info('Incident recovery notification sent', [
                        'incident_id' => $incident['id'],
                        'olt' => $oltName,
                        'port' => $portCoordinate,
                        'url' => $incidentUrl,
                    ]);
                    $this->info("Notifikasi pemulihan terkirim: {$oltName} {$portCoordinate}");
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

                // Status port yang memenuhi threshold saat ini.
                $current = [];

                foreach ($grouped as $key => $group) {
                    $los = $group['onts'];

                    $losCount = count($los);

                    $this->line(
                        "{$key} => Total LOS: {$losCount}"
                    );

                    // Belum memenuhi threshold.
                    if ($losCount < $threshold) {
                        if ($debug) {
                            $alarmLog->debug('Mass LOS threshold not met', [
                                'olt' => $group['olt'],
                                'frame' => $group['frame'],
                                'slot' => $group['slot'],
                                'port' => $group['port'],
                                'los_count' => $losCount,
                                'threshold' => $threshold,
                            ]);
                        }

                        continue;
                    }

                    // Tandai port sedang mengalami mass LOS.
                    $current[$key] = true;

                    // Jangan kirim notifikasi berulang.
                    if (isset($previous[$key])) {
                        $this->line(
                            "Notifikasi dilewati: {$key} "
                            . "(LOS masih berlangsung)"
                        );
                        if ($debug) {
                            $alarmLog->debug('Mass LOS notification skipped: already notified', [
                                'olt' => $group['olt'],
                                'frame' => $group['frame'],
                                'slot' => $group['slot'],
                                'port' => $group['port'],
                                'los_count' => $losCount,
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
                        $alarmLog->warning('Mass LOS alarm has no matching incident record', [
                            'olt' => $group['olt'],
                            'olt_id' => $oltId,
                            'frame' => $group['frame'],
                            'slot' => $group['slot'],
                            'port' => $group['port'],
                            'los_count' => $losCount,
                            'threshold' => $threshold,
                        ]);
                    }

                    // Susun pesan Telegram.
                    $message =
                        "🚨 *GANGGUAN MASSAL (GAMAS)*\n\n"
                        ."-----------------------------\n"
                        . ($incident ? "• Incident: `#{$incident->id}`\n" : '')
                        . ($incidentUrl ? "• Detail: {$incidentUrl}\n" : '')
                        . "• OLT: `{$group['olt']}`\n"
                        . "• Port GPON: `{$portCoordinate}`\n"
                        . (filled($portDescription) ? "• Deskripsi port: `{$portDescription}`\n" : '')
                        . "• Total ONT LOS: *{$losCount}*\n"
                        . "• Threshold: {$threshold} ONT\n"
                        . "• Interval scan: {$interval} detik\n\n";

                    $message .= "*🔴 DAFTAR ONT LOS*\n";

                    foreach ($los as $ont) {
                        $ontId = $ont['ontId'];
                        $cause = $ont['lastDownCause'] ?? '-';

                        $message .=
                            "• ONT ID: `{$ontId}`"
                            . " — {$cause}\n";
                    }

                    $message .=
                        "\n⚠️ *Gangguan LOS terdeteksi "
                        . "pada port GPON.*";

                    // Kirim notifikasi Telegram.
                    $telegram->sendMessage($chatId, $message);
                    $alarmLog->info('Mass LOS notification sent', [
                        'incident_id' => $incident?->id,
                        'olt' => $group['olt'],
                        'olt_id' => $oltId,
                        'frame' => $group['frame'],
                        'slot' => $group['slot'],
                        'port' => $group['port'],
                        'los_count' => $losCount,
                        'threshold' => $threshold,
                        'url' => $incidentUrl,
                    ]);

                    $this->warn(
                        "MASS LOS: {$group['olt']} "
                        . "{$portCoordinate} "
                        . "({$losCount} ONTs)"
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
