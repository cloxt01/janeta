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
        {--no-optical : Lewati data optik}
        {--no-wan : Lewati pembacaan IP WAN}
        {--detail : Ambil detail per-ONT (lambat)}
        {--prune : Hapus ONT yang sudah tidak ada di port yang di-scan}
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
        foreach ($olts as $olt) {
            $this->info("Mulai scraping OLT {$olt->name} ({$olt->host})".($debug ? ' [DEBUG]' : ''));

            try {
                $res = $manager->bulk($olt, [
                    'ports' => $this->option('ports'),
                    'optical' => ! $this->option('no-optical'),
                    'wan' => ! $this->option('no-wan'),
                    'detail' => $this->option('smart') ? 'smart' : (bool) $this->option('detail'),
                    'prune' => (bool) $this->option('prune'),
                    'model' => (bool) $this->option('model'),
                    'debug' => $debug,
                ], ! $this->option('no-save'), null, $progress);

                $meta = $res['meta'];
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

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
