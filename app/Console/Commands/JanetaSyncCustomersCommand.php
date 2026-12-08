<?php

namespace App\Console\Commands;

use App\Models\CustomerCache;
use App\Support\AddressParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class JanetaSyncCustomersCommand extends Command
{
    protected $signature = 'janeta:sync-customers
        {--dry-run : Baca dan tampilkan ringkasan tanpa menyimpan}
        {--chunk=1000 : Jumlah baris per batch}';

    protected $description = 'Sinkron data pelanggan non-sensitif dari database billing (read-only) ke customers_cache';

    /**
     * Hanya kolom ini yang pernah dibaca. Nama, telepon, email, password, dan VA
     * TIDAK diambil. Jangan ganti ke select('*').
     */
    private const COLUMNS = [
        'customer_id', 'kode_isp', 'branch_id', 'area_id', 'sub_area_id', 'status_customer', 'address',
    ];

    public function handle(): int
    {
        if (! config('database.connections.billing.host')) {
            $this->error('Koneksi billing belum dikonfigurasi (BILLING_DB_HOST dst. di .env).');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $stats = ['read' => 0, 'skipped' => 0, 'parsed' => 0, 'unparsed' => 0];
        $now = now();

        try {
            DB::connection('billing')
                ->table('tbl_customers')
                ->select(self::COLUMNS)
                ->whereNotNull('customer_id')
                ->orderBy('customer_id')
                ->chunk(max(100, (int) $this->option('chunk')), function ($rows) use ($dry, $now, &$stats) {
                    $batch = [];

                    foreach ($rows as $row) {
                        $stats['read']++;
                        $addr = AddressParser::parse($row->address);

                        $addr['blok'] !== null ? $stats['parsed']++ : $stats['unparsed']++;

                        $batch[] = [
                            'customer_id' => (string) $row->customer_id,
                            'kode_isp' => $row->kode_isp,
                            'branch_id' => $row->branch_id,
                            'area_id' => $row->area_id,
                            'sub_area_id' => $row->sub_area_id,
                            'status_customer' => $row->status_customer,
                            'address' => $row->address,
                            'jalan' => $addr['jalan'],
                            'blok' => $addr['blok'],
                            'nomor' => $addr['nomor'],
                            'synced_at' => $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if (! $dry && $batch) {
                        CustomerCache::upsert(
                            $batch,
                            ['customer_id'],
                            ['kode_isp', 'branch_id', 'area_id', 'sub_area_id', 'status_customer',
                                'address', 'jalan', 'blok', 'nomor', 'synced_at', 'updated_at']
                        );
                    }
                });
        } catch (\Throwable $e) {
            // Pesan pengecualian PDO bisa memuat host/user; tampilkan ringkas.
            $this->error('Gagal membaca database billing: '.class_basename($e));
            report($e);

            return self::FAILURE;
        }

        $this->info("Dibaca: {$stats['read']} pelanggan. Blok terbaca: {$stats['parsed']}, tidak terbaca: {$stats['unparsed']}.");
        $dry ? $this->comment('Dry-run: tidak ada yang disimpan.') : $this->info('Tersimpan ke customers_cache.');

        return self::SUCCESS;
    }
}
