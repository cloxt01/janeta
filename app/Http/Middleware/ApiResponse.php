<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        $response = $next($request);

        if ($response instanceof RedirectResponse) {
            return response()->json([
                'message' => session('success') ?? session('error'),
                'redirect' => $response->getTargetUrl(),
            ]);
        }

        return $response;
    }
}
