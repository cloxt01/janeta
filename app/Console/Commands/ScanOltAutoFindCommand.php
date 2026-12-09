<?php

namespace App\Console\Commands;

use App\Jobs\ProcessAutoProvision;
use App\Events\AutoProvisionStatusUpdated;
use App\Models\Olt;
use App\Models\OltOntAutofind;
use App\Models\OltProvisionRequest;
use App\Services\OltService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ScanOltAutoFindCommand extends Command
{
    protected $signature = 'janeta:olt-autofind {--olt= : Scan satu OLT berdasarkan nama}';
    protected $description = 'Scan Huawei ONT AutoFind dan cocokkan permintaan auto provisioning berdasarkan SN';

    public function handle(OltService $service): int
    {
        $query = Olt::query()->where('is_active', true)->where('connection_type', 'ssh')->where('ssh_enabled', true);
        if ($name = $this->option('olt')) $query->where('name', strtoupper($name));

        $failed = false;
        $scanStartedAt = now();
        foreach ($query->orderBy('id')->get() as $olt) {
            try {
                $found = $service->scanAutoFind($olt->name);
                foreach ($found as $item) {
                    $row = OltOntAutofind::firstOrNew([
                        'olt_id' => $olt->id,
                        'serial_number' => strtoupper($item['serial_number']),
                    ]);
                    if (!$row->exists) $row->first_seen_at = now();
                    if (!in_array($row->status, ['done', 'processing'], true)) $row->status = 'pending';
                    $row->fill($item);
                    $row->serial_number = strtoupper($item['serial_number']);
                    $row->last_seen_at = now();
                    $row->save();
                }
                $this->info($olt->name.': '.count($found).' ONT ditemukan.');
            } catch (\Throwable $e) {
                $failed = true;
                Log::error('OLT AutoFind scan failed', ['olt' => $olt->name, 'error' => $e->getMessage()]);
                $this->error($olt->name.': '.$e->getMessage());
            }
        }

        // Cocokkan setelah seluruh OLT dalam putaran scan selesai, agar SN
        // yang muncul di lebih dari satu OLT tidak langsung diprovision sembarang.
        // --olt hanya memindai satu OLT; jangan mengambil keputusan global dari scan parsial.
        $waiting = $this->option('olt')
            ? collect()
            : OltProvisionRequest::where('status', 'waiting_autofind')->get();
        foreach ($waiting as $request) {
            try {
                DB::transaction(function () use ($request, $scanStartedAt) {
                    $locked = OltProvisionRequest::whereKey($request->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status !== 'waiting_autofind') return;

                    $matches = OltOntAutofind::where('serial_number', $locked->serial_number)
                        ->whereIn('status', ['pending', 'error'])
                        ->where('last_seen_at', '>=', $scanStartedAt)
                        ->orderByDesc('last_seen_at')
                        ->get();
                    $oltIds = $matches->pluck('olt_id')->unique();

                    if ($oltIds->count() > 1) {
                        $locked->update([
                            'status' => 'failed',
                            'last_error' => 'SN ditemukan pada lebih dari satu OLT. Provisioning otomatis dihentikan untuk mencegah salah registrasi.',
                        ]);
                        DB::afterCommit(fn () => AutoProvisionStatusUpdated::dispatch(
                            $locked->fresh(), 'SN ditemukan pada lebih dari satu OLT; provisioning dihentikan.'
                        ));
                        return;
                    }

                    if ($oltIds->count() === 1) {
                        $ont = $matches->first();
                        $locked->update([
                            'status' => 'matched',
                            'autofind_id' => $ont->id,
                            'olt_id' => $ont->olt_id,
                            'last_error' => null,
                        ]);
                        ProcessAutoProvision::dispatch($locked->id)->onQueue('olt')->afterCommit();
                        DB::afterCommit(fn () => AutoProvisionStatusUpdated::dispatch(
                            $locked->fresh(), 'AutoFind menemukan SN. Provisioning masuk antrean.'
                        ));
                        $this->info('Auto provision queued: '.$locked->serial_number);
                    }
                });
            } catch (\Throwable $e) {
                $failed = true;
                Log::error('Auto provision matching failed', [
                    'request_id' => $request->id,
                    'serial_number' => $request->serial_number,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
