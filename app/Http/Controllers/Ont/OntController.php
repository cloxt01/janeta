<?php

namespace App\Http\Controllers\Ont;

use App\Http\Controllers\AuditController;
use App\Http\Controllers\Controller;
use App\Models\OltServiceRequest;
use App\Services\Requests\OntRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OntController extends Controller
{
    protected AuditController $auditController;

    protected OntRequestService $ontRequestService;

    public function __construct(
        AuditController $auditController,
        OntRequestService $ontRequestService
    ) {
        $this->auditController = $auditController;
        $this->ontRequestService = $ontRequestService;
    }

    public function control(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'string', 'in:restart,activate,deactivate'],
            'olt' => ['required', 'string', 'max:100'],
            'frame' => ['required', 'regex:/^\d+$/'],
            'slot' => ['required', 'regex:/^\d+$/'],
            'port' => ['required', 'regex:/^\d+$/'],
            'ont_id' => ['required', 'regex:/^\d+$/'],
        ]);

        $operation = match ($data['action']) {
            'restart' => 'ont.restart',
            'activate' => 'ont.activate',
            'deactivate' => 'ont.deactivate',
        };

        abort_unless(
            $request->user()->hasPermission($operation),
            403,
            'Anda tidak memiliki izin untuk operasi ini.'
        );

        $coordinate = sprintf(
            '%s %s/%s/%s:%s',
            strtoupper($data['olt']),
            $data['frame'],
            $data['slot'],
            $data['port'],
            $data['ont_id']
        );

        $message = match ($data['action']) {
            'restart' => "Restart ONT {$coordinate} dimasukkan ke antrean.",
            'activate' => "Aktivasi ONT {$coordinate} dimasukkan ke antrean.",
            'deactivate' => "Penonaktifan ONT {$coordinate} dimasukkan ke antrean.",
        };

        $task = $this->ontRequestService->enqueue(
            $request->user(),
            $operation,
            [
                'olt' => strtoupper($data['olt']),
                'frame' => $data['frame'],
                'slot' => $data['slot'],
                'port' => $data['port'],
                'ont_id' => $data['ont_id'],
            ]
        );

        $this->auditController->audit(
            $request,
            'ont.'.$operation,
            $message,
            $task
        );

        return response()->json([
            'status' => 202,
            'message' => $message,
            'data' => [
                'request_id' => $task->uuid,
                'operation' => $task->operation,
                'status' => $task->status,
            ],
        ], 202);
    }

    public function lookup(Request $request): JsonResponse
    {
        $operation = 'ont.lookup';

        $data = $request->validate([
            'id' => ['required', 'string', 'max:100'],
            'wifi' => ['nullable', 'boolean'],
            'mode' => ['nullable', 'in:description,serial,location'],
            'olt' => ['required_if:mode,location', 'string', 'exists:olts,name'],
            'frame' => ['required_if:mode,location', 'nullable', 'integer', 'min:0'],
            'slot' => ['required_if:mode,location', 'nullable', 'integer', 'min:0'],
            'port' => ['required_if:mode,location', 'nullable', 'integer', 'min:0'],
            'ont_id' => ['required_if:mode,location', 'nullable', 'integer', 'min:0'],
        ]);

        abort_unless(
            $request->user()->hasPermission($operation),
            403,
            'Anda tidak memiliki izin untuk operasi ini.'
        );

        $id = trim($data['id']);

        if ($id === '') {
            return response()->json([
                'message' => 'ID customer wajib diisi.',
            ], 422);
        }

        $message = 'Pencarian ONT berhasil dimasukkan ke antrean.';

        $task = $this->ontRequestService->enqueue(
            $request->user(),
            $operation,
            [
                'id' => $id,
                'mode' => $data['mode'] ?? null,
                'olt' => $data['olt'] ?? null,
                'frame' => $data['frame'] ?? null,
                'slot' => $data['slot'] ?? null,
                'port' => $data['port'] ?? null,
                'ont_id' => $data['ont_id'] ?? null,
                'wifi' => $request->boolean('wifi'),
            ],
            $message
        );

        $this->auditController->audit(
            $request,
            $operation,
            'Pencarian ONT untuk ID '.$id.' dimasukkan ke antrean.',
            $task
        );

        return response()->json([
            'status' => 202,
            'message' => $message,
            'data' => [
                'request_id' => $task->uuid,
                'operation' => $task->operation,
                'status' => $task->status,
            ],
        ], 202);
    }

    public function processingData(string $uuid): JsonResponse
    {
        $request = $this->findOwnedRequest($uuid);

        return response()->json([
            'html' => view('layouts.partials.ont.processing', ['request' => $request])->render(),
        ]);
    }

    public function resultData(string $uuid): JsonResponse
    {
        $request = $this->findOwnedRequest($uuid);
        $view = $request->status === 'completed'
            ? 'layouts.partials.ont.result'
            : 'layouts.partials.ont.processing';

        return response()->json([
            'html' => view($view, ['request' => $request])->render(),
        ]);
    }

    /**
     * Endpoint untuk membaca status request.
     * Digunakan saat halaman pertama dibuka dan sebagai fallback Reverb.
     */
    public function requestStatus(string $uuid): JsonResponse
    {
        $request = $this->findOwnedRequest($uuid);

        return response()->json([
            'request_id' => $request->uuid,
            'operation' => $request->operation,
            'status' => $request->status,
            'message' => $this->statusMessage($request),
            'result' => $request->result,
            'error' => $request->error,
            'finished' => in_array($request->status, [
                'completed',
                'failed',
            ], true),
        ]);
    }

    /**
     * Pastikan request hanya dapat diakses pemiliknya.
     */
    private function findOwnedRequest(string $uuid): OltServiceRequest
    {
        return OltServiceRequest::query()
            ->where('uuid', $uuid)
            ->where('user_id', auth()->id())
            ->firstOrFail();
    }

    /**
     * Pesan status request.
     */
    private function statusMessage(OltServiceRequest $request): string
    {
        return match ($request->status) {
            'queued' => 'Requests masuk antrean.',
            'running' => 'JANETA sedang memproses request.',
            'completed' => 'Proses berhasil diselesaikan.',
            'failed' => 'Proses gagal dijalankan.',
            default => 'Menunggu status proses.',
        };
    }
}
