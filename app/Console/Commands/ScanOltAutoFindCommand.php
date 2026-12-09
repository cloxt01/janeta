<?php

namespace App\Console\Commands;

use App\Models\Olt;
use App\Models\OltOntAutofind;
use App\Services\OltService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ScanOltAutoFindCommand extends Command
{
    protected $signature = 'janeta:olt-autofind {--olt= : Scan satu OLT berdasarkan nama}';
    protected $description = 'Scan Huawei ONT AutoFind dari seluruh OLT SSH aktif';

    public function handle(OltService $service): int
    {
        $query = Olt::query()->where('is_active', true)->where('connection_type', 'ssh')->where('ssh_enabled', true);
        if ($name = $this->option('olt')) $query->where('name', strtoupper($name));
        $failed = false;
        foreach ($query->orderBy('id')->get() as $olt) {
            try {
                $found = $service->scanAutoFind($olt->name);
                $seen = [];
                foreach ($found as $item) {
                    $seen[] = $item['serial_number'];
                    $row = OltOntAutofind::firstOrNew(['olt_id'=>$olt->id, 'serial_number'=>$item['serial_number']]);
                    if (!$row->exists) $row->first_seen_at = now();
                    if (!in_array($row->status, ['done', 'processing'], true)) $row->status = 'pending';
                    $row->fill($item);
                    $row->last_seen_at = now();
                    $row->save();
                }
                // Jangan menghapus baris yang tidak terlihat lagi; status pending dipertahankan sebagai histori.
                $this->info($olt->name.': '.count($found).' ONT ditemukan.');
            } catch (\Throwable $e) {
                $failed = true;
                Log::error('OLT AutoFind scan failed', ['olt'=>$olt->name, 'error'=>$e->getMessage()]);
                $this->error($olt->name.': '.$e->getMessage());
            }
        }
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
