<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAtlasAccess
{
    /**
     * Restrict Atlas to operational roles explicitly approved for geographic network visibility.
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            $request->user()?->hasRole(['admin', 'super-admin', 'noc']),
            403
        );

        return $next($request);
    }
}
