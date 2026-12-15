<?php

namespace App\Console\Commands;

use App\Models\Olt;
use App\Scraper\Exceptions\ScraperException;
use App\Scraper\ScrapeManager;
use Illuminate\Console\Command;

class ScrapeOltCommand extends Command
{
    protected $signature = 'scraper:scrape {olt? : ID atau nama OLT}
        {--all : Scrape semua OLT aktif yang mengaktifkan SSH}
        {--ports=* : Port F/S/P (kosong = auto-discovery)}
        {--detail : Ambil detail per-ONT (lambat)}
        {--no-save : Jangan simpan ke DB}
        {--smart : Detail hanya untuk ONT baru / status berubah}
        {--model : Ambil tipe/model ONT (hanya ONT online yang belum punya model)}';

    protected $description = 'Scrape ONT pada satu atau seluruh OLT (sinkron, tanpa queue). Gunakan -v untuk debug.';

    public function handle(ScrapeManager $manager): int
    {
        $arg = $this->argument('olt');
        if ($this->option('all') && $arg) {
            $this->error('Gunakan argumen OLT atau --all, bukan keduanya.');

            return self::FAILURE;
        }

        if ($this->option('all')) {
            $olts = Olt::query()
                ->where('is_active', true)
                ->where('ssh_enabled', true)
                ->orderBy('id')
                ->get();
            if ($olts->isEmpty()) {
                $this->info('Tidak ada OLT aktif dengan SSH yang diaktifkan.');

                return self::SUCCESS;
            }
        } elseif ($arg) {
            $olt = ctype_digit($arg)
                ? Olt::find((int) $arg)
                : Olt::where('name', trim($arg))->first();
            if (! $olt) {
                $this->error("OLT '{$arg}' tidak ditemukan di database aplikasi.");

                return self::FAILURE;
            }
            $olts = collect([$olt]);
        } else {
            $this->error('Tentukan ID/nama OLT atau gunakan --all.');

            return self::FAILURE;
        }

        $debug = $this->output->isVerbose();   // -v / -vv / -vvv
        $start = microtime(true);

        $progress = function (string $msg, string $level = 'info') use ($start, $debug): void {
            if ($level === 'debug' && ! $debug) {
                return;
            }
            $e = (int) (microtime(true) - $start);
            $clock = sprintf('%02d:%02d', intdiv($e, 60), $e % 60);

            $line = match ($level) {
                'phase' => "<fg=cyan;options=bold>[{$clock}] ▶ {$msg}</>",
                'warn' => "<fg=yellow>[{$clock}]   ! {$msg}</>",
                'error' => "<fg=red>[{$clock}]   ✗ {$msg}</>",
                'debug' => "<fg=gray>[{$clock}]     · {$msg}</>",
                default => "[{$clock}]   · {$msg}",
            };
            $this->line($line);
        };

        $failed = false;
        $completedScans = [];
        foreach ($olts as $olt) {
            $this->info("Mulai scraping OLT {$olt->name} ({$olt->host})".($debug ? ' [DEBUG]' : ''));

            try {
                $res = $manager->bulk($olt, [
                    'ports' => $this->option('ports'),
                    'detail' => $this->option('smart') ? 'smart' : (bool) $this->option('detail'),
                    'model' => (bool) $this->option('model'),
                    'debug' => $debug,
                    'defer_reconcile' => (bool) $this->option('all'),
                ], ! $this->option('no-save'), null, $progress);

                $meta = $res['meta'];
                if ($this->option('all') && ! $this->option('no-save')) {
                    $completedScans[] = ['olt' => $olt, 'meta' => $meta];
                }
                $this->newLine();
                $this->info("OLT {$olt->name}: {$meta['total']} ONT, {$meta['error_count']} error, {$meta['duration_ms']} ms, "
                    .($meta['saved'] ? 'tersimpan ke DB' : 'TIDAK disimpan')
                    ." (run {$meta['run_id']})");

                foreach ($res['data']['errors'] as $e) {
                    $this->warn("  {$e['port']}: {$e['error']}");
                }
                $failed = $failed || (bool) $res['data']['errors'];
            } catch (ScraperException $exception) {
                $this->error("OLT {$olt->name}: {$exception->getMessage()}");
                $failed = true;
            }
        }

        // When scanning all OLTs, reconcile only after every OLT completed successfully.
        // This lets a globally unique SN move from one OLT to another without being archived
        // merely because the old OLT happened to be scanned first.
        if ($this->option('all') && ! $this->option('no-save') && ! $failed) {
            $archived = 0;
            foreach ($completedScans as $scan) {
                $meta = $scan['meta'];
                $archived += $manager->reconcileSnapshots(
                    $scan['olt'],
                    $meta['run_id'],
                    $meta['scanned_ports'],
                    $meta['started_at']
                );
            }
            $this->info("Rekonsiliasi seluruh OLT selesai: {$archived} ONT dipindahkan ke histori.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
