<?php

namespace App\Console\Commands;

use App\Models\IncidentPort;
use App\Models\Olt;
use App\Services\IncidentRecorder;
use App\Services\IncidentRecoveryNotifier;
use App\Scraper\Exceptions\ScraperException;
use App\Scraper\ScrapeManager;
use Illuminate\Console\Command;

class ScrapeIncidentPortsCommand extends Command
{
    protected $signature = 'scraper:incident-ports';

    protected $description = 'Refresh status ONT only on ports with active incidents.';

    public function handle(
        ScrapeManager $manager,
        IncidentRecorder $incidentRecorder,
        IncidentRecoveryNotifier $incidentNotifier
    ): int {
        $incidents = IncidentPort::query()
            ->whereNull('resolved_at')
            ->get(['olt_id', 'frame', 'slot', 'port']);

        if ($incidents->isEmpty()) {
            $this->info('Tidak ada incident aktif.');

            return self::SUCCESS;
        }

        $portsByOlt = $incidents
            ->groupBy('olt_id')
            ->map(fn ($items) => $items
                ->map(fn (IncidentPort $incident) => "{$incident->frame}/{$incident->slot}/{$incident->port}")
                ->unique()
                ->values()
                ->all());
        $olts = Olt::query()->whereIn('id', $portsByOlt->keys())->get()->keyBy('id');
        $failed = false;
        $scannedPorts = [];

        foreach ($portsByOlt as $oltId => $ports) {
            $olt = $olts->get($oltId);
            if (! $olt || ! $olt->is_active || ! $olt->ssh_enabled) {
                $this->error("Incident OLT ID {$oltId} tidak ditemukan, tidak aktif, atau SSH dinonaktifkan.");
                $failed = true;

                continue;
            }

            $this->info("Memeriksa status ONT di {$olt->name}: ".implode(', ', $ports));
            $progress = function (string $message, string $level = 'info'): void {
                if ($level === 'error' || $level === 'warn') {
                    $this->warn($message);
                } elseif ($level === 'phase') {
                    $this->line($message);
                }
            };

            try {
                $result = $manager->scrapeIncidentPorts($olt, $ports, $progress);
                $meta = $result['meta'];
                $this->info("{$olt->name}: {$meta['total']} ONT diperbarui, {$meta['error_count']} error, "
                    ."{$meta['duration_ms']} ms (run {$meta['run_id']}).");

                foreach ($result['data']['errors'] as $error) {
                    $this->error("  {$error['port']}: {$error['error']}");
                }
                $failedPorts = array_column($result['data']['errors'], 'port');
                foreach ($ports as $port) {
                    if (in_array($port, $failedPorts, true)) {
                        continue;
                    }

                    [$frame, $slot, $portNumber] = array_map('intval', explode('/', $port));
                    $scannedPorts[] = [
                        'olt_id' => $olt->id,
                        'frame' => $frame,
                        'slot' => $slot,
                        'port' => $portNumber,
                    ];
                }
                $failed = $failed || (bool) $result['data']['errors'];
            } catch (ScraperException $exception) {
                $this->error("OLT {$olt->name}: {$exception->getMessage()}");
                $failed = true;
            }
        }

        if ($scannedPorts !== []) {
            $resolvedIncidents = $incidentRecorder->syncMassOffline(
                [],
                max(1, (int) config('janeta.alarm_threshold', 8)),
                $scannedPorts
            );
            $sentNotifications = $incidentNotifier->sendResolved($resolvedIncidents);

            if ($resolvedIncidents !== []) {
                $this->info(count($resolvedIncidents).' incident berhasil ditandai selesai.');
                if ($sentNotifications < count($resolvedIncidents)) {
                    $this->warn('Notifikasi resolve tidak terkirim; periksa JANETA_ALARM_CHAT_ID dan alarms.log.');
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
