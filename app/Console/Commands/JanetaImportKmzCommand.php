<?php

namespace App\Console\Commands;

use App\Services\Network\KmzImporter;
use Illuminate\Console\Command;

class JanetaImportKmzCommand extends Command
{
    protected $signature = 'janeta:import-kmz
        {file : Path ke file .kmz atau .kml}
        {--dry-run : Hanya tampilkan ringkasan, tidak menyimpan ke database}';

    protected $description = 'Impor titik ODP dari KMZ masterplan ke tabel odps';

    public function handle(KmzImporter $importer): int
    {
        $file = (string) $this->argument('file');

        try {
            $rows = $importer->parse($file);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $s = $importer->summarize($rows);

        $this->info("Titik ODP-like ditemukan: {$s['total']} (bernama {$s['named']}, belum bernama {$s['unnamed']})");

        foreach (['branch' => 'Per cabang', 'kind' => 'Per jenis folder', 'splitter' => 'Per splitter',
            'rk' => 'Per RK', 'cluster' => 'Cluster terbanyak'] as $key => $title) {
            $this->newLine();
            $this->line("<options=bold>{$title}</>");
            $this->table(['Nilai', 'Jumlah'], collect($s[$key])->map(fn ($n, $k) => [$k, $n])->values()->all());
        }

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->comment('Dry-run: tidak ada yang disimpan.');

            return self::SUCCESS;
        }

        $saved = $importer->import($file);
        $this->newLine();
        $this->info("Tersimpan/diperbarui: {$saved} baris.");

        return self::SUCCESS;
    }
}
