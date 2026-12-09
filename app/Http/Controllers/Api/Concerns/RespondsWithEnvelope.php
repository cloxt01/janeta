<?php

namespace App\\Http\\Controllers\\Api\\Concerns;

use App\\Models\\ApiClient;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;

trait RespondsWithEnvelope
{
    protected function ok(mixed $data, array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => (object) $meta,
        ], $status);
    }

    protected function fail(
        string $code,
        string $message,
        int $status = 400,
        array $details = []
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => (object) $details,
            ],
        ], $status);
    }

    protected function client(Request $request): ?ApiClient
    {
        return $request->attributes->get('api_client');
    }
}
