<?php

namespace App\Jobs;

use App\Models\Olt;
use App\Models\OltOntAutofind;
use App\Models\OltProvisionLog;
use App\Models\OltProvisionRequest;
use App\Models\OltServicePackage;
use App\Events\AutoProvisionStatusUpdated;
use App\Services\OltService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessAutoProvision implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 180;
    public bool $failOnTimeout = true;

    public function __construct(public int $requestId)
    {
        $this->onQueue('olt');
    }

    public function middleware(): array
    {
        $request = OltProvisionRequest::with('olt')->find($this->requestId);
        $oltKey = strtolower((string) ($request?->olt?->name ?? 'auto-provision-global'));

        return [
            (new WithoutOverlapping("olt:{$oltKey}"))
                ->releaseAfter(5)
                ->expireAfter(240),
        ];
    }

    public function failed(?Throwable $exception): void
    {
        $request = OltProvisionRequest::find($this->requestId);
        if (!$request || in_array($request->status, ['completed', 'failed', 'cancelled'], true)) {
            return;
        }

        $message = $exception?->getMessage() ?: 'Job provisioning berhenti sebelum selesai.';
        $request->update(['status' => 'failed', 'last_error' => $message]);
        AutoProvisionStatusUpdated::dispatch($request->fresh(), 'Provisioning gagal pada queue worker.');

        if ($request->autofind) {
            $request->autofind->update(['status' => 'error', 'last_error' => $message]);
        }

        Log::error('Auto provision job marked failed by queue worker', [
            'request_id' => $request->id,
            'error' => $message,
        ]);
    }

    public function handle(OltService $service): void
    {
        $request = DB::transaction(function () {
            $request = OltProvisionRequest::whereKey($this->requestId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($request->status !== 'matched') {
                return null;
            }

            $request->update(['status' => 'processing', 'last_error' => null]);

            return $request->fresh();
        });

        if (!$request) {
            return;
        }

        AutoProvisionStatusUpdated::dispatch($request, 'ONT sedang diprovision ke OLT.');

        $autofind = OltOntAutofind::find($request->autofind_id);
        $package = OltServicePackage::whereKey($request->package_id)
            ->where('is_active', true)
            ->first();
        $olt = $request->olt_id ? Olt::find($request->olt_id) : null;

        try {
            if (!$autofind || !$olt || !$package || (int) $package->olt_id !== (int) $request->olt_id || (int) $autofind->olt_id !== (int) $request->olt_id) {
                throw new \RuntimeException('Data AutoFind, OLT, atau service package tidak lagi tersedia.');
            }

            if (strtoupper($autofind->serial_number) !== strtoupper($request->serial_number)) {
                throw new \RuntimeException('Serial number AutoFind tidak cocok dengan permintaan provisioning.');
            }

            foreach (['ont_lineprofile_id', 'ont_srvprofile_id', 'gemport', 'vlan_id'] as $field) {
                if ((int) $package->{$field} < 1) {
                    throw new \RuntimeException("Konfigurasi package {$field} belum lengkap.");
                }
            }

            $result = $service->provisionAutoFindOnt([
                'olt_name' => $olt->name,
                'olt_id' => $olt->id,
                'frame' => $autofind->frame,
                'slot' => $autofind->slot,
                'port' => $autofind->port,
                'serial_number' => $request->serial_number,
                'description' => $request->description ?: ($request->customer_id ?: $request->serial_number),
                'ont_lineprofile_id' => $package->ont_lineprofile_id,
                'ont_srvprofile_id' => $package->ont_srvprofile_id,
                'gemport' => $package->gemport,
                'vlan_id' => $package->vlan_id,
            ]);

            foreach (($result['commands'] ?? []) as [$command, $output]) {
                OltProvisionLog::create([
                    'olt_id' => $olt->id,
                    'serial_number' => $request->serial_number,
                    'customer_id' => $request->customer_id,
                    'package_id' => $package->id,
                    'step' => str_starts_with($command, 'ont add') ? 'ont_add'
                        : (str_starts_with($command, 'ont ipconfig') ? 'ont_ipconfig'
                        : (str_starts_with($command, 'service-port') ? 'service_port'
                        : (str_starts_with($command, 'display ont info') ? 'profile_check' : 'check'))),
                    'success' => !preg_match('/Failure\s*:|Error\s*:|Unknown command|Parameter error/i', $output),
                    'command' => $command,
                    'output' => $output,
                ]);
            }

            DB::transaction(function () use ($request, $autofind, $result) {
                $request->update([
                    'status' => 'completed',
                    'ont_id' => $result['ont_id'] ?? null,
                    'last_error' => null,
                ]);
                $autofind->update(['status' => 'done', 'last_error' => null]);
            });

            AutoProvisionStatusUpdated::dispatch($request->fresh(), 'Provisioning berhasil diselesaikan.');

            Log::info('Auto provision completed', [
                'request_id' => $request->id,
                'serial_number' => $request->serial_number,
                'olt_id' => $olt->id,
                'ont_id' => $result['ont_id'] ?? null,
            ]);
        } catch (Throwable $e) {
            DB::transaction(function () use ($request, $autofind, $e) {
                $request->update(['status' => 'failed', 'last_error' => $e->getMessage()]);
                if ($autofind) {
                    $autofind->update(['status' => 'error', 'last_error' => $e->getMessage()]);
                }
                OltProvisionLog::create([
                    'olt_id' => $request->olt_id,
                    'serial_number' => $request->serial_number,
                    'customer_id' => $request->customer_id,
                    'package_id' => $request->package_id,
                    'step' => 'provision',
                    'success' => false,
                    'command' => null,
                    'output' => $e->getMessage(),
                ]);
            });

            AutoProvisionStatusUpdated::dispatch($request->fresh(), 'Provisioning gagal: '.$e->getMessage());

            Log::error('Auto provision job failed', [
                'request_id' => $request->id,
                'serial_number' => $request->serial_number,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
