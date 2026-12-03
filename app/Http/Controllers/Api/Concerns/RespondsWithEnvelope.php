<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\ApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait RespondsWithEnvelope
{
    protected function ok(mixed $data, array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => (object) $meta], $status);
    }

    protected function client(Request $r): ?ApiClient
    {
        return $r->attributes->get('api_client');
    }
}
