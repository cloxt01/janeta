<?php

namespace App\Support;

final class OntRemotePortalUrl
{
    public static function forIp(?string $ip): ?string
    {
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $ip === '0.0.0.0') {
            return null;
        }

        $template = (string) config('janeta.ont_remote_portal_url', 'https://{ip}');
        if (! str_contains($template, '{ip}')) {
            return null;
        }

        $url = str_replace('{ip}', $ip, $template);
        $parts = parse_url($url);
        if (! in_array($parts['scheme'] ?? null, ['http', 'https'], true) || ($parts['host'] ?? null) !== $ip) {
            return null;
        }

        return $url;
    }
}
