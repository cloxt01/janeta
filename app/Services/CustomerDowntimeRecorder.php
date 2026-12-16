<?php

namespace App\Services;

use App\Models\CustomerDowntimeHistory;
use App\Models\Olt;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CustomerDowntimeRecorder
{
    /**
     * Record a transition using the same successful summary row that feeds ont_snapshots.
     * Repeated checkpoints are idempotent: an ONT can have only one open outage at a time.
     */
    public function record(Olt $olt, array $ont, ?string $previousState): void
    {
        $state = strtolower(trim((string) ($ont['run_state'] ?? '')));
        if (! in_array($state, ['online', 'offline'], true)) {
            return;
        }

        $serial = strtoupper(trim((string) ($ont['serial_number'] ?? '')));
        if ($serial === '') {
            return;
        }

        DB::connection('mysql')->transaction(function () use ($olt, $ont, $previousState, $state, $serial) {
            $open = CustomerDowntimeHistory::query()
                ->where('serial_number', $serial)
                ->where('status', 'ONGOING')
                ->lockForUpdate()
                ->latest('down_at')
                ->first();

            if ($state === 'offline') {
                if ($open) {
                    // Keep customer and position metadata current without opening duplicate incidents.
                    $open->update([
                        'customer_id' => $ont['customer_id'] ?? $open->customer_id,
                        'olt_id' => $olt->id,
                        'frame' => $ont['frame'],
                        'slot' => $ont['slot'],
                        'port' => $ont['port'],
                        'ont_id' => $ont['ont_id'],
                        'down_cause' => $ont['last_down_cause'] ?? $open->down_cause,
                    ]);
                    return;
                }

                // Huawei summary timestamps are d-m-Y H:i:s. On first observation of an
                // already-offline ONT, use the OLT event time; otherwise fall back to scrape time.
                $downAt = $this->parseOltTime($ont['last_down_time'] ?? null) ?? now();
                CustomerDowntimeHistory::create([
                    'olt_id' => $olt->id,
                    'customer_id' => $ont['customer_id'] ?? null,
                    'serial_number' => $serial,
                    'frame' => $ont['frame'],
                    'slot' => $ont['slot'],
                    'port' => $ont['port'],
                    'ont_id' => $ont['ont_id'],
                    'down_at' => $downAt,
                    'down_cause' => $ont['last_down_cause'] ?? null,
                    'status' => 'ONGOING',
                ]);
                return;
            }

            if (! $open) {
                return;
            }

            $upAt = $this->parseOltTime($ont['last_up_time'] ?? null) ?? now();
            if ($upAt->lt($open->down_at)) {
                $upAt = now()->greaterThan($open->down_at) ? now() : $open->down_at->copy();
            }

            $open->update([
                'up_at' => $upAt,
                'duration_seconds' => max(0, $open->down_at->diffInSeconds($upAt, false)),
                'status' => 'RECOVERED',
                'customer_id' => $ont['customer_id'] ?? $open->customer_id,
            ]);
        });
    }

    private function parseOltTime(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '' || trim($value) === '-') {
            return null;
        }

        try {
            return Carbon::createFromFormat('d-m-Y H:i:s', trim($value), config('app.timezone'));
        } catch (\Throwable) {
            try {
                return Carbon::parse($value, config('app.timezone'));
            } catch (\Throwable) {
                return null;
            }
        }
    }
}
