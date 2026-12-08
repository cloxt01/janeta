<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneOntSnapshotHistoryCommand extends Command
{
    protected $signature = 'scraper:prune-snapshot-history';

    protected $description = 'Delete ONT snapshot history older than the configured retention period.';

    public function handle(): int
    {
        $retentionDays = (int) config('scraper.history_retention_days', 30);

        if ($retentionDays < 0) {
            $this->error('SCRAPER_HISTORY_RETENTION_DAYS cannot be negative.');

            return self::FAILURE;
        }

        if ($retentionDays === 0) {
            $this->comment('Retensi histori snapshot dinonaktifkan.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($retentionDays);
        $connection = DB::connection('billing');
        $deleted = 0;

        do {
            $ids = $connection->table('ont_snapshots_log')
                ->where('captured_at', '<', $cutoff)
                ->orderBy('captured_at')
                ->orderBy('id')
                ->limit(1000)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted += $connection->table('ont_snapshots_log')
                ->whereIn('id', $ids)
                ->delete();
        } while (true);

        $this->info("Menghapus {$deleted} baris histori snapshot sebelum {$cutoff->toDateTimeString()}.");

        return self::SUCCESS;
    }
}
