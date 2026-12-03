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
        if ($debug) {
            config(['janeta.debug_enabled' => true]);
            $logPath = storage_path('logs/olt-'.now()->format('Y-m-d').'.log');
            $this->info("Mode debug aktif. Log detail OLT: {$logPath}");
        }

        if (!$chatId) {
            $this->error('JANETA_ALARM_CHAT_ID belum dikonfigurasi.');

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

        while (true) {
            try {
                // Scan seluruh port GPON yang dikonfigurasi.
                $scanStartedAt = hrtime(true);
                if ($debug) {
                    $this->line('['.now()->format('H:i:s').'] Memulai scan alarm OLT...');
                }

                $progress = $debug
                    ? function (string $event, array $context) use ($scanStartedAt): void {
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

                $resolvedIncidents = $incidentRecorder->syncMassLos($grouped, $threshold);
                $oltIds = Olt::whereIn(
                    'name',
                    collect($grouped)->pluck('olt')->unique()
                )->pluck('id', 'name');
                $incidentsByPort = Incident::query()
                    ->whereIn('olt_id', $oltIds->values())
                    ->orderByRaw('CASE WHEN resolved_at IS NULL THEN 0 ELSE 1 END')
                    ->orderByDesc('id')
                    ->get(['id', 'olt_id', 'frame', 'slot', 'port'])
                    ->unique(fn (Incident $incident): string => OltPortDescription::positionKey(
                        $incident->olt_id,
                        $incident->frame,
                        $incident->slot,
                        $incident->port
                    ))
                    ->keyBy(fn (Incident $incident): string => OltPortDescription::positionKey(
                        $incident->olt_id,
                        $incident->frame,
                        $incident->slot,
                        $incident->port
                    ));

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
                    $incident = $oltId === null
                        ? null
                        : $incidentsByPort->get(OltPortDescription::positionKey(
                            $oltId,
                            $group['frame'],
                            $group['slot'],
                            $group['port']
                        ));
                    $incidentUrl = $incident ? route('incidents.show', $incident->id) : null;

                    if ($incident === null) {
                        $this->warn("ID incident tidak ditemukan untuk {$group['olt']} {$portCoordinate}.");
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

            } catch (\Throwable $e) {
                report($e);

                $this->error(
                    'Monitoring error: ' . $e->getMessage()
                );
            }

            $this->info(
                "Menunggu {$interval} detik sebelum scan berikutnya..."
            );

            sleep($interval);
        }

        return self::SUCCESS;
    }
}
