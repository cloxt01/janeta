<?php

namespace App\\Console\\Commands;

use App\\Services\\Cacti\\CactiDatabase;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;
use Throwable;

class SyncCactiCommand extends Command
{
    protected $signature = 'janeta:cacti-sync {--discover : Only discover Cacti schema and device/interface metadata}';
    protected $description = 'Synchronize read-only Cacti monitoring metadata into JANETA';

    public function handle(CactiDatabase $cacti): int
    {
        $runId = (string) Str::uuid();
        $logId = DB::table('cacti_sync_logs')->insertGetId([
            'run_uuid' => $runId,
            'status' => 'running',
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $db = $cacti->connection();
            foreach (['host', 'data_local', 'data_template_data', 'data_template_rrd'] as $table) {
                if (! $cacti->hasTable($table)) {
                    throw new RuntimeException("Tabel Cacti '{$table}' tidak ditemukan.");
                }
            }

            $hostColumns = $cacti->columns('host');
            $localColumns = $cacti->columns('data_local');
            $templateColumns = $cacti->columns('data_template_data');
            $rrdColumns = $cacti->columns('data_template_rrd');

            $hosts = $db->table('host')->orderBy('id')->limit((int) config('cacti.sync_limit', 500))->get();
            $devicesSeen = 0;

            foreach ($hosts as $host) {
                $raw = (array) $host;
                $hostId = (int) ($raw['id'] ?? 0);
                if (! $hostId) continue;

                $hostname = $raw['hostname'] ?? null;
                $description = $raw['description'] ?? null;
                $ip = $raw['host'] ?? ($raw['hostname'] ?? null);
                $disabled = array_key_exists('disabled', $raw) ? (string) $raw['disabled'] : 'off';

                DB::table('cacti_devices')->updateOrInsert(
                    ['cacti_host_id' => $hostId],
                    [
                        'hostname' => $hostname,
                        'description' => $description,
                        'management_ip' => $ip,
                        'is_enabled' => ! in_array(strtolower($disabled), ['on', '1', 'yes', 'true'], true),
                        'metadata' => json_encode(['source_columns' => $hostColumns]),
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $devicesSeen++;
            }

            DB::table('cacti_sync_logs')->where('id', $logId)->update([
                'status' => 'success',
                'devices_seen' => $devicesSeen,
                'message' => 'Device metadata tersinkron. Interface/RRD discovery menunggu verifikasi struktur RRD Cacti.',
                'finished_at' => now(),
                'updated_at' => now(),
            ]);

            $this->info("Cacti discovery selesai: {$devicesSeen} device ditemukan.");
            $this->line('Kolom host: '.implode(', ', $hostColumns));
            $this->line('Kolom data_local: '.implode(', ', $localColumns));
            $this->line('Kolom data_template_data: '.implode(', ', $templateColumns));
            $this->line('Kolom data_template_rrd: '.implode(', ', $rrdColumns));

            return self::SUCCESS;
        } catch (Throwable $e) {
            DB::table('cacti_sync_logs')->where('id', $logId)->update([
                'status' => 'failed',
                'message' => mb_substr($e->getMessage(), 0, 60000),
                'finished_at' => now(),
                'updated_at' => now(),
            ]);
            report($e);
            $this->error('Cacti sync gagal: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
