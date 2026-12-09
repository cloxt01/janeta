<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\AutoProvisionStatusUpdated;
use App\Http\Controllers\Api\Concerns\RespondsWithEnvelope;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessAutoProvision;
use App\Models\OltOntAutofind;
use App\Models\OltProvisionRequest;
use App\Models\OltServicePackage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AutoProvisionController extends Controller
{
    use RespondsWithEnvelope;

    /**
     * GET /api/v1/provisioning/packages
     */
    public function packages()
    {
        return $this->ok(
            OltServicePackage::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'ont_lineprofile_id', 'ont_srvprofile_id', 'gemport', 'vlan_id'])
        );
    }

    /**
     * POST /api/v1/provisioning/requests
     * Push a serial number into AutoFind provisioning workflow.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'serial_number' => ['required', 'string', 'min:8', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
            'package_id' => ['required', 'integer', 'exists:olt_service_packages,id'],
            'customer_id' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.-]+$/'],
        ]);

        $serial = strtoupper($data['serial_number']);
        $package = OltServicePackage::query()
            ->whereKey($data['package_id'])
            ->where('is_active', true)
            ->first();

        if (!$package) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'PACKAGE_INACTIVE', 'message' => 'Paket tidak aktif atau tidak ditemukan.'],
            ], 422);
        }

        foreach (['ont_lineprofile_id', 'ont_srvprofile_id', 'gemport', 'vlan_id'] as $field) {
            if ((int) $package->{$field} < 1) {
                return response()->json([
                    'success' => false,
                    'error' => ['code' => 'PACKAGE_INCOMPLETE', 'message' => "Konfigurasi paket {$field} belum lengkap."],
                ], 422);
            }
        }

        $result = DB::transaction(function () use ($serial, $data) {
            $existing = OltProvisionRequest::where('serial_number', $serial)
                ->lockForUpdate()->first();

            if ($existing && in_array($existing->status, ['waiting_autofind', 'matched', 'processing', 'completed'], true)) {
                return ['conflict' => true, 'request' => $existing];
            }

            $record = OltProvisionRequest::updateOrCreate(
                ['serial_number' => $serial],
                [
                    'package_id' => $data['package_id'],
                    'customer_id' => $data['customer_id'] ?? null,
                    'created_by' => null,
                    'status' => 'waiting_autofind',
                    'autofind_id' => null,
                    'olt_id' => null,
                    'ont_id' => null,
                    'last_error' => null,
                ]
            );

            $found = OltOntAutofind::where('serial_number', $serial)
                ->whereIn('status', ['pending', 'error'])
                ->where('last_seen_at', '>=', now()->subMinutes(2))
                ->orderByDesc('last_seen_at')
                ->get();

            $oltIds = $found->pluck('olt_id')->unique()->values();

            if ($oltIds->count() > 1) {
                $record->update([
                    'status' => 'failed',
                    'last_error' => 'SN ditemukan pada lebih dari satu OLT. Tentukan OLT secara manual sebelum provisioning.',
                ]);
            } elseif ($oltIds->count() === 1) {
                $ont = $found->first();
                $record->update([
                    'status' => 'matched',
                    'autofind_id' => $ont->id,
                    'olt_id' => $ont->olt_id,
                ]);
                ProcessAutoProvision::dispatch($record->id)->onQueue('olt')->afterCommit();
            }

            return ['conflict' => false, 'request' => $record->fresh()];
        });

        if ($result['conflict']) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'DUPLICATE_SERIAL_NUMBER',
                    'message' => 'SN ini sudah memiliki permintaan aktif atau sudah selesai.',
                ],
                'data' => [
                    'id' => $result['request']->id,
                    'status' => $result['request']->status,
                ],
            ], 409);
        }

        $provision = $result['request'];
        AutoProvisionStatusUpdated::dispatch(
            $provision,
            $provision->status === 'waiting_autofind'
                ? 'Permintaan API tersimpan. Menunggu AutoFind.'
                : ($provision->status === 'matched'
                    ? 'SN ditemukan. Provisioning masuk antrean.'
                    : $provision->last_error)
        );

        return response()->json([
            'success' => true,
            'message' => $provision->status === 'matched'
                ? 'Provisioning berhasil dimasukkan ke antrean.'
                : ($provision->status === 'failed'
                    ? $provision->last_error
                    : 'Request tersimpan dan menunggu AutoFind.'),
            'data' => [
                'id' => $provision->id,
                'serial_number' => $provision->serial_number,
                'package' => $package->name,
                'status' => $provision->status,
                'status_url' => route('scraper.api.provisioning.show', $provision->id),
                'created_at' => $provision->created_at?->toIso8601String(),
            ],
        ], 202);
    }

    /**
     * GET /api/v1/provisioning/requests/{provisionRequest}
     */
    public function show(OltProvisionRequest $provisionRequest)
    {
        $provisionRequest->load(['package:id,name', 'olt:id,name']);

        return $this->ok([
            'id' => $provisionRequest->id,
            'serial_number' => $provisionRequest->serial_number,
            'customer_id' => $provisionRequest->customer_id,
            'package' => $provisionRequest->package?->name,
            'olt' => $provisionRequest->olt?->name,
            'ont_id' => $provisionRequest->ont_id,
            'status' => $provisionRequest->status,
            'last_error' => $provisionRequest->last_error,
            'created_at' => $provisionRequest->created_at?->toIso8601String(),
            'updated_at' => $provisionRequest->updated_at?->toIso8601String(),
        ]);
    }

    /**
     * GET /api/v1/provisioning/requests
     */
    public function index(Request $request)
    {
        $query = OltProvisionRequest::with(['package:id,name', 'olt:id,name'])->latest('id');

        if ($request->filled('serial_number')) {
            $query->where('serial_number', strtoupper($request->query('serial_number')));
        }

        if ($request->filled('status')) {
            $request->validate([
                'status' => ['string', 'in:waiting_autofind,matched,processing,completed,failed,cancelled'],
            ]);
            $query->where('status', $request->query('status'));
        }

        $perPage = max(1, min((int) $request->query('per_page', 30), 100));
        $page = $query->paginate($perPage);

        return $this->ok(
            $page->getCollection()->map(fn ($item) => [
                'id' => $item->id,
                'serial_number' => $item->serial_number,
                'package' => $item->package?->name,
                'olt' => $item->olt?->name,
                'ont_id' => $item->ont_id,
                'status' => $item->status,
                'last_error' => $item->last_error,
                'created_at' => $item->created_at?->toIso8601String(),
                'updated_at' => $item->updated_at?->toIso8601String(),
            ]),
            ['pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ]]
        );
    }
}
