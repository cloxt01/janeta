<?php

namespace App\Services;

use App\Models\Incident;
use App\Models\IncidentPort;
use App\Models\Olt;
use App\Models\OltPortCoverageSnapshot;
use App\Models\OltPortSnapshot;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Ringkasan satu layar untuk dashboard TV (/tv).
 *
 * Dashboard TV tidak menggambar port. Port diagregasi menjadi area (bintang),
 * dan hanya port bermasalah yang dikirim sebagai daftar alarm.
 */
final class TvDashboardSnapshotBuilder
{
    public const SEVERITY_OK = 0;
    public const SEVERITY_WARNING = 1;
    public const SEVERITY_CRITICAL = 2;

    private const CACHE_KEY = 'tv-dashboard.snapshot';

    /**
     * Snapshot di-cache singkat agar beberapa TV yang terbuka bersamaan
     * tidak menggandakan query ke database.
     */
    public function cached(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            (int) config('janeta.tv.cache_seconds', 10),
            fn (): array => $this->build()
        );
    }

    public function build(): array
    {
        $olts = Olt::query()
            ->where('is_active', true)
            ->where('ssh_enabled', true)
            ->pluck('name', 'id');

        $ports = OltPortSnapshot::query()
            ->whereIn('olt_id', $olts->keys())
            ->get(['olt_id', 'frame', 'slot', 'port', 'total_ont', 'online', 'los', 'dying_gasp', 'scanned_at']);

        $coverage = OltPortCoverageSnapshot::query()
            ->whereIn('olt_id', $olts->keys())
            ->get()
            ->keyBy(fn (OltPortCoverageSnapshot $row): string => $this->key($row->olt_id, $row->frame, $row->slot, $row->port));

        $incidentPorts = IncidentPort::query()
            ->whereNull('resolved_at')
            ->get(['incident_id', 'olt_id', 'frame', 'slot', 'port', 'started_at'])
            ->keyBy(fn (IncidentPort $row): string => $this->key($row->olt_id, $row->frame, $row->slot, $row->port));

        $areas = [];
        $issues = [];
        $ontTotal = 0;
        $ontOnline = 0;
        $latestScan = null;

        foreach ($ports as $port) {
            $key = $this->key($port->olt_id, $port->frame, $port->slot, $port->port);
            $total = (int) $port->total_ont;
            $online = min($total, (int) $port->online);
            $los = (int) $port->los;
            $incident = $incidentPorts->get($key);
            $severity = $this->severity($total, $online, $los, $incident !== null);

            $ontTotal += $total;
            $ontOnline += $online;

            if ($port->scanned_at && (! $latestScan || $port->scanned_at->greaterThan($latestScan))) {
                $latestScan = $port->scanned_at;
            }

            $areaNames = $this->names($coverage->get($key)?->areas);
            $subAreaNames = $this->names($coverage->get($key)?->sub_areas);

            // Satu port bisa melayani beberapa area. Bobot dibagi rata supaya
            // total ONT tetap sama dengan jumlah port, bukan terhitung ganda.
            $share = $areaNames === [] ? 0 : $total / count($areaNames);

            foreach ($areaNames as $name) {
                $areas[$name] ??= ['name' => $name, 'severity' => self::SEVERITY_OK, 'ont' => 0.0, 'ports' => [], 'ports_issue' => 0, 'sub_areas' => [], 'olts' => []];
                $areas[$name]['ont'] += $share;
                $areas[$name]['ports'][$key] = [
                    'olt' => (string) ($olts[$port->olt_id] ?? 'OLT '.$port->olt_id),
                    'position' => $port->frame.'/'.$port->slot.'/'.$port->port,
                ];
                foreach ($subAreaNames as $subAreaName) {
                    $areas[$name]['sub_areas'][$subAreaName] = true;
                }
                $areas[$name]['olts'][(string) ($olts[$port->olt_id] ?? 'OLT '.$port->olt_id)] = true;

                if ($severity > self::SEVERITY_OK) {
                    $areas[$name]['ports_issue']++;
                    $areas[$name]['severity'] = max($areas[$name]['severity'], $severity);
                }
            }

            if ($severity === self::SEVERITY_OK) {
                continue;
            }

            $issues[] = [
                'olt' => (string) ($olts[$port->olt_id] ?? 'OLT '.$port->olt_id),
                'position' => $port->frame.'/'.$port->slot.'/'.$port->port,
                'severity' => $severity,
                'label' => $this->label($total, $online, $los, $incident !== null),
                'total_ont' => $total,
                'offline' => max(0, $total - $online),
                'los' => $los,
                'areas' => array_slice($areaNames, 0, 3),
                'areas_more' => max(0, count($areaNames) - 3),
                'sub_areas_count' => count($subAreaNames),
                'since' => $incident?->started_at?->toIso8601String(),
                'incident_id' => $incident?->incident_id,
            ];
        }

        usort($issues, fn (array $a, array $b): int => [$b['severity'], $b['offline']] <=> [$a['severity'], $a['offline']]);

        $areaList = array_values($areas);
        usort($areaList, fn (array $a, array $b): int => [$b['severity'], $b['ont']] <=> [$a['severity'], $a['ont']]);

        $areaTotal = count($areaList);
        $areaIssue = count(array_filter($areaList, fn (array $a): bool => $a['severity'] > self::SEVERITY_OK));
        $maxAreas = max(1, (int) config('janeta.tv.max_areas', 24));
        // Semua area bermasalah selalu tampil; sisa slot diisi area sehat terbesar.
        $keep = max($maxAreas, $areaIssue);
        $visibleAreas = array_map(fn (array $a): array => [
            'name' => $a['name'],
            'severity' => $a['severity'],
            'ont' => (int) round($a['ont']),
            'ports_issue' => $a['ports_issue'],
            'ports' => count($a['ports']),
            'sub_areas' => array_keys($a['sub_areas']),
            'olts' => array_keys($a['olts']),
        ], $areaList);

        return [
            'generated_at' => now()->toIso8601String(),
            'summary' => [
                'ont_total' => $ontTotal,
                'ont_online' => $ontOnline,
                'ports_issue' => count($issues),
                'ports_critical' => count(array_filter($issues, fn (array $i): bool => $i['severity'] === self::SEVERITY_CRITICAL)),
                'areas_total' => $areaTotal,
                'areas_issue' => $areaIssue,
                'areas_hidden' => 0,
                'incidents_active' => Incident::query()->whereNull('resolved_at')->count(),
                'last_scan_at' => $latestScan?->toIso8601String(),
                'stale' => $this->isStale($latestScan),
            ],
            'areas' => $visibleAreas,
            'issues' => array_slice($issues, 0, (int) config('janeta.tv.max_issues', 6)),
            'issues_total' => count($issues),
        ];
    }

    /**
     * Kritis: port masuk incident aktif, atau seluruh ONT-nya offline.
     * Waspada: LOS massal (bukan satu-dua ONT yang memang sering mati).
     */
    public function severity(int $total, int $online, int $los, bool $inIncident): int
    {
        if ($inIncident || ($total > 0 && $online === 0)) {
            return self::SEVERITY_CRITICAL;
        }

        $minOnt = (int) config('janeta.tv.warn_min_los', 3);
        $ratio = (float) config('janeta.tv.warn_los_ratio', 0.25);

        if ($total > 0 && $los >= $minOnt && ($los / $total) >= $ratio) {
            return self::SEVERITY_WARNING;
        }

        return self::SEVERITY_OK;
    }

    private function label(int $total, int $online, int $los, bool $inIncident): string
    {
        if ($total > 0 && $online === 0) {
            return 'DOWN';
        }

        if ($inIncident || $los > 0) {
            return 'LOS';
        }

        return 'GANGGUAN';
    }

    private function isStale(?CarbonInterface $latestScan): bool
    {
        if (! $latestScan) {
            return true;
        }

        return $latestScan->lt(now()->subMinutes((int) config('janeta.tv.stale_after_minutes', 5)));
    }

    /** @return list<string> */
    private function names(?string $list): array
    {
        if ($list === null || trim($list) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $list)), fn (string $n): bool => $n !== ''));
    }

    private function key(int|string $olt, int|string $frame, int|string $slot, int|string $port): string
    {
        return implode(':', [(int) $olt, (int) $frame, (int) $slot, (int) $port]);
    }
}
