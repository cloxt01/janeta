<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('X-API-Key') ?: $request->bearerToken();
        if (! $key) {
            return $this->deny('missing_api_key', 'API key tidak ditemukan (header X-API-Key).', 401);
        }

        $client = ApiClient::where('key_hash', hash('sha256', $key))->where('is_active', true)->first();
        if (! $client) {
            return $this->deny('invalid_api_key', 'API key tidak valid.', 401);
        }
        if ($client->allowed_ips && ! IpUtils::checkIp((string) $request->ip(), $client->allowed_ips)) {
            return $this->deny('ip_not_allowed', 'IP tidak diizinkan untuk API key ini.', 403);
        }

        $client->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('api_client', $client);

        return $next($request);
    }

    private function deny(string $code, string $message, int $status)
    {
        return response()->json(['success' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }
}
