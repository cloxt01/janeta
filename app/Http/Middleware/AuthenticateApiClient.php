<?php

namespace App\\Http\\Middleware;

use App\\Http\\Controllers\\Api\\Concerns\\RespondsWithEnvelope;
use App\\Models\\ApiClient;
use Closure;
use Illuminate\\Http\\Request;
use Symfony\\Component\\HttpFoundation\\IpUtils;
use Symfony\\Component\\HttpFoundation\\Response;

class AuthenticateApiClient
{
    use RespondsWithEnvelope;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('X-API-Key') ?: $request->bearerToken();

        if (! $key) {
            return $this->fail(
                'missing_api_key',
                'API key tidak ditemukan. Kirim melalui header X-API-Key.',
                401
            );
        }

        $client = ApiClient::query()
            ->where('key_hash', hash('sha256', $key))
            ->where('is_active', true)
            ->first();

        if (! $client) {
            return $this->fail('invalid_api_key', 'API key tidak valid atau tidak aktif.', 401);
        }

        if ($client->allowed_ips && ! IpUtils::checkIp((string) $request->ip(), $client->allowed_ips)) {
            return $this->fail('ip_not_allowed', 'Alamat IP tidak diizinkan untuk API key ini.', 403);
        }

        $client->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('api_client', $client);

        return $next($request);
    }
}
