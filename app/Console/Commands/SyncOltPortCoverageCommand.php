<?php

namespace App\Console\Commands;

use App\Models\Olt;
use App\Models\OltPortSnapshot;
use App\Services\OltPortCoverageSyncService;
use Illuminate\Console\Command;

class SyncOltPortCoverageCommand extends Command
{
    protected $signature = 'janeta:sync-port-coverage {--olt= : Limit sync to an OLT ID}';

    protected $description = 'Rebuild OLT port geographic coverage links using Billing sub-area IDs';

    public function handle(OltPortCoverageSyncService $coverageSync): int
    {
        $olts = Olt::query()
            ->when($this->option('olt'), fn ($query, $oltId) => $query->whereKey((int) $oltId))
            ->get();

        if ($olts->isEmpty()) {
            $this->warn('Tidak ada OLT yang cocok.');
            return self::SUCCESS;
        }

        $total = 0;

        foreach ($olts as $olt) {
            $positions = OltPortSnapshot::query()
                ->where('olt_id', $olt->id)
                ->get(['frame', 'slot', 'port'])
                ->map(fn ($row) => [(int) $row->frame, (int) $row->slot, (int) $row->port])
                ->unique(fn (array $position) => implode(':', $position))
                ->values()
                ->all();

            $synced = $coverageSync->syncScannedPorts($olt, $positions, false);
            $total += $synced;
            $this->info(sprintf('%s: %d port diperbarui.', $olt->name, $synced));
        }

        $this->info(sprintf('Selesai. Total %d port coverage diproses.', $total));

        return self::SUCCESS;
    }
}
