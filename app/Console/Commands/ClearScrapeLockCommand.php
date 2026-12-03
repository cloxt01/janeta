<?php

namespace App\Console\Commands;

use App\Models\Olt;
use App\Models\ScrapeRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ClearScrapeLockCommand extends Command
{
    protected $signature = 'scraper:clear-lock
        {olt : ID atau nama OLT}
        {--force : Lepaskan lock dan tandai run aktif sebagai gagal}';

    protected $description = 'Lepaskan lock scraping yang tertinggal setelah proses berhenti paksa';

    public function handle(): int
    {
        if (! $this->option('force')) {
            $this->error('Pastikan proses scraping OLT sudah berhenti, lalu jalankan ulang dengan --force.');

            return self::FAILURE;
        }

        $arg = trim($this->argument('olt'));
        $olt = ctype_digit($arg)
            ? Olt::find((int) $arg)
            : Olt::where('name', $arg)->first();

        if (! $olt) {
            $this->error("OLT '{$arg}' tidak ditemukan di database aplikasi.");

            return self::FAILURE;
        }

        $updatedRuns = ScrapeRun::query()
            ->where('olt_id', $olt->id)
            ->where('status', 'running')
            ->update([
                'status' => 'failed',
                'error' => 'Scraping dihentikan; lock dibersihkan manual.',
                'finished_at' => now(),
            ]);

        Cache::lock("scraper:olt:{$olt->id}", (int) config('scraper.lock.ttl_seconds'))
            ->forceRelease();

        $this->info("Lock scraping OLT {$olt->name} berhasil dibersihkan.");
        $this->line("Riwayat scrape berstatus running ditandai failed: {$updatedRuns}.");
        $this->warn('Command ini tidak menghentikan proses PHP yang masih berjalan.');

        return self::SUCCESS;
    }
}
