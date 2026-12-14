<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\AutoProvisionStatusUpdated;
use App\Http\Controllers\Api\Concerns\RespondsWithEnvelope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAutoProvisionRequest;
use App\Http\Requests\Api\V1\StoreAutoProvisionRequest;
use App\Http\Resources\Api\V1\AutoProvisionRequestResource;
use App\Jobs\ProcessAutoProvision;
use App\Models\Olt;
use App\Models\OltOntAutofind;
use App\Models\OltProvisionRequest;
use App\Models\OltServicePackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AutoProvisionController extends Controller
{
    use RespondsWithEnvelope;

    /**
     * GET /api/v1/provisioning/packages
     * 
     * Mengambil daftar paket layanan yang aktif untuk provisioning.
     */
    public function packages(): JsonResponse
    {
        $packages = OltServicePackage::query()->where('is_active', true)
            ->when(request()->filled('olt_id'), fn ($query) => $query->where('olt_id', request()->integer('olt_id')))
            ->orderBy('name')->get(['id', 'olt_id', 'name', 'ont_lineprofile_id', 'ont_srvprofile_id', 'gemport', 'vlan_id']);

        return $this->ok($packages);
    }

    /**
     * POST /api/v1/provisioning/requests
     *
     * Menyimpan ke antrean provisioning.
     */
    public function store(StoreAutoProvisionRequest $request): JsonResponse
    {
        $input = $request->validated();
        $serial = strtoupper($input['serial_number']);

        $olt = Olt::query()->whereKey($input['olt_id'])->where('is_active', true)->where('connection_type', 'ssh')->where('ssh_enabled', true)->first();
        if (! $olt) return $this->fail('olt_unavailable', 'OLT tujuan tidak aktif atau tidak mendukung SSH.', 422, ['olt_id' => ['Pilih OLT SSH yang aktif.']]);
        $package = OltServicePackage::query()->whereKey($input['package_id'])->where('olt_id', $olt->id)->where('is_active', true)->first();

        if (! $package) {
            return $this->fail(
                'package_inactive',
                'Paket layanan tidak aktif atau tidak ditemukan.',
                422,
                ['package_id' => ['Pilih paket layanan yang aktif.']]
            );
        }

        $incompleteFields = collect([
            'ont_lineprofile_id',
            'ont_srvprofile_id',
            'gemport',
            'vlan_id',
        ])->filter(fn (string $field): bool => (int) $package->{$field} < 1)->values();

        if ($incompleteFields->isNotEmpty()) {
            return $this->fail(
                'package_incomplete',
                'Konfigurasi paket layanan belum lengkap.',
                422,
                ['package' => ['Field belum dikonfigurasi: '.$incompleteFields->implode(', ')]]
            );
        }

        $result = DB::transaction(function () use ($serial, $input, $olt): array {
            $existing = OltProvisionRequest::query()
                ->where('serial_number', $serial)
                ->lockForUpdate()
                ->first();

            if ($existing && in_array($existing->status, [
                'waiting_autofind',
                'matched',
                'processing',
                'completed',
            ], true)) {
                return [
                    'conflict' => true,
                    'request' => $existing,
                ];
            }

            $provision = OltProvisionRequest::query()->updateOrCreate(
                ['serial_number' => $serial],
                [
                    'package_id' => $input['package_id'],
                    'olt_id' => $olt->id,
                    'description' => trim($input['description']),
                    'customer_id' => trim($input['description']),
                    'created_by' => null,
                    'status' => 'waiting_autofind',
                    'autofind_id' => null,
                    'ont_id' => null,
                    'last_error' => null,
                ]
            );

            $matches = $this->findRecentAutofindMatches($serial, $olt->id);
            $oltIds = $matches->pluck('olt_id')->unique()->values();

            if ($oltIds->count() > 1) {
                $provision->update([
                    'status' => 'failed',
                    'last_error' => 'SN ditemukan pada lebih dari satu OLT. Tentukan OLT secara manual sebelum provisioning.',
                ]);
            } elseif ($oltIds->count() === 1) {
                $match = $matches->first();

                $provision->update([
                    'status' => 'matched',
                    'autofind_id' => $match->id,
                    'olt_id' => $match->olt_id,
                ]);

                ProcessAutoProvision::dispatch($provision->id)
                    ->onQueue('olt')
                    ->afterCommit();
            }

            return [
                'conflict' => false,
                'request' => $provision->fresh(['package:id,name', 'olt:id,name']),
            ];
        });

        if ($result['conflict']) {
            $duplicate = $result['request'];

            return $this->fail(
                'duplicate_serial_number',
                'SN ini sudah memiliki permintaan aktif atau sudah selesai.',
                409,
                [
                    'request_id' => $duplicate->id,
                    'status' => $duplicate->status,
                ]
            );
        }

        /** @var OltProvisionRequest $provision */
        $provision = $result['request'];

        $message = match ($provision->status) {
            'matched' => 'SN ditemukan. Provisioning berhasil dimasukkan ke antrean.',
            'failed' => $provision->last_error ?: 'Permintaan provisioning gagal diproses.',
            default => 'Request tersimpan dan menunggu AutoFind.',
        };

        AutoProvisionStatusUpdated::dispatch($provision, $message);

        return $this->ok([
            'id' => $provision->id,
            'serial_number' => $provision->serial_number,
            'olt_id' => $olt->id,
            'olt' => $olt->name,
            'description' => $provision->description,
            'customer_id' => $provision->customer_id,
            'package' => $package->name,
            'status' => $provision->status,
            'status_url' => route('scraper.api.provisioning.show', $provision->id),
            'created_at' => $provision->created_at?->toIso8601String(),
        ], [], 202);
    }

    /**
     * GET /api/v1/provisioning/requests
     * 
     * Mengambil daftar permintaan provisioning dengan filter opsional.
     */
    public function index(IndexAutoProvisionRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $query = OltProvisionRequest::query()
            ->with(['package:id,name', 'olt:id,name'])
            ->when(
                filled($filters['serial_number'] ?? null),
                fn ($query) => $query->where('serial_number', strtoupper($filters['serial_number']))
            )
            ->when(
                filled($filters['status'] ?? null),
                fn ($query) => $query->where('status', $filters['status'])
            )
            ->latest('id');

        $page = $query->paginate($filters['per_page'] ?? 30);

        return $this->ok(
            AutoProvisionRequestResource::collection($page->getCollection())->resolve(),
            [
                'pagination' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                ],
                'filters' => [
                    'serial_number' => $filters['serial_number'] ?? null,
                    'status' => $filters['status'] ?? null,
                ],
            ]
        );
    }

    /**
     * GET /api/v1/provisioning/requests/{provisionRequest}
     */
    public function show(OltProvisionRequest $provisionRequest): JsonResponse
    {
        $provisionRequest->load(['package:id,name', 'olt:id,name']);

        return $this->ok(
            (new AutoProvisionRequestResource($provisionRequest))->resolve()
        );
    }

    /**
     * Ambil data AutoFind terbaru agar request yang baru masuk bisa langsung
     * diproses tanpa menunggu siklus scheduler berikutnya.
     */
    private function findRecentAutofindMatches(string $serial, int $oltId)
    {
        return OltOntAutofind::query()->where('olt_id', $oltId)
            ->where('serial_number', $serial)
            ->whereIn('status', ['pending', 'error'])
            ->where('last_seen_at', '>=', now()->subMinutes(2))
            ->orderByDesc('last_seen_at')
            ->get();
    }
}
