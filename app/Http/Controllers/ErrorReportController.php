<?php

namespace App\Http\Controllers;

use App\Models\ErrorReport;
use App\Services\ErrorReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Throwable;

class ErrorReportController extends Controller
{
    public function store(Request $request, ErrorReportService $reports): JsonResponse
    {
        $data = $request->validate([
            'request_id' => ['nullable', 'uuid'],
            'type' => ['required', 'string', 'max:80'],
            'message' => ['required', 'string', 'max:5000'],
            'url' => ['nullable', 'string', 'max:2048'],
            'method' => ['nullable', 'string', 'max:12'],
            'http_status' => ['nullable', 'integer', 'between:400,599'],
            'context' => ['nullable', 'array'],
            'context.stack' => ['nullable', 'string', 'max:12000'],
            'context.component' => ['nullable', 'string', 'max:160'],
        ]);

        $requestId = $data['request_id'] ?? (string) Str::uuid();
        $context = $data['context'] ?? [];

        // Do not accept or persist arbitrary form fields, cookies, headers, or tokens.
        $report = ErrorReport::create([
            'request_id' => $requestId,
            'user_id' => $request->user()?->id,
            'type' => $data['type'],
            'message' => $data['message'],
            'url' => $data['url'] ?? $request->headers->get('referer'),
            'method' => $data['method'] ?? null,
            'http_status' => $data['http_status'] ?? null,
            'user_agent' => Str::limit((string) $request->userAgent(), 1000),
            'context' => $context,
        ]);

        try {
            $reports->notifyAdministrators([
                'request_id' => $requestId,
                'type' => $report->type,
                'message' => $report->message,
                'url' => $report->url,
                'method' => $report->method,
                'http_status' => $report->http_status,
                'user_name' => $request->user()?->name ?? 'Guest',
                'occurred_at' => now()->toDateTimeString(),
                'context' => $context,
            ]);
        } catch (Throwable $exception) {
            Log::warning('Pengiriman error report ke administrator gagal.', [
                'request_id' => $requestId,
                'error' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Laporan berhasil dikirim ke administrator.',
            'request_id' => $requestId,
        ], 201);
    }
}
