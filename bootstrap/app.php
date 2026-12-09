<?php

use App\\Http\\Middleware\\AdminMiddleware;
use App\\Http\\Middleware\\ApiResponse;
use App\\Http\\Middleware\\AuthenticateApiClient;
use App\\Http\\Middleware\\CheckPermission;
use App\\Http\\Middleware\\EnsureLocationAuthorized;
use App\\Scraper\\Exceptions\\OltBusyException;
use App\\Scraper\\Exceptions\\ScraperException;
use Illuminate\\Foundation\\Application;
use Illuminate\\Foundation\\Configuration\\Exceptions;
use Illuminate\\Foundation\\Configuration\\Middleware;
use Illuminate\\Http\\Request;
use Illuminate\\Validation\\ValidationException;
use Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'location.required' => EnsureLocationAuthorized::class,
            'api.response' => ApiResponse::class,
            'admin' => AdminMiddleware::class,
            'permission' => CheckPermission::class,
            'api.client' => AuthenticateApiClient::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'validation_failed',
                    'message' => 'Data yang dikirim tidak valid.',
                    'details' => (object) $exception->errors(),
                ],
            ], 422);
        });

        $exceptions->render(function (ScraperException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $response = response()->json([
                'success' => false,
                'error' => [
                    'code' => $exception->errorCode(),
                    'message' => $exception->getMessage(),
                    'details' => (object) [],
                ],
            ], $exception->status());

            if ($exception instanceof OltBusyException) {
                $response->header('Retry-After', (string) $exception->retryAfter);
            }

            return $response;
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'not_found',
                        'message' => 'Resource tidak ditemukan.',
                        'details' => (object) [],
                    ],
                ], 404);
            }

            return null;
        });
    })->create();
