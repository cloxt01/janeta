<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApiResponse;
use App\Http\Middleware\AuthenticateApiClient;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureLocationAuthorized;
use App\Http\Middleware\EnsureAtlasAccess;
use App\Http\Middleware\RequestCorrelationId;
use App\Scraper\Exceptions\OltBusyException;
use App\Scraper\Exceptions\ScraperException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    // Explicitly discover Artisan commands, including the long-running JANETA alarm monitor.
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
        \App\Console\Commands\JanetaAlarmCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(RequestCorrelationId::class);
        $middleware->alias([
            'location.required' => EnsureLocationAuthorized::class,
            'api.response' => ApiResponse::class,
            'atlas.access' => EnsureAtlasAccess::class,
            'admin' => AdminMiddleware::class,
            'permission' => CheckPermission::class,
            'api.client' => AuthenticateApiClient::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $exception): void {
            $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
            if ($status < 500) return;
            $request = request();
            $requestId = $request->attributes->get('request_id') ?: (string) \Illuminate\Support\Str::uuid();
            try {
                app(\App\Services\ErrorReportService::class)->notifyAdministrators([
                    'request_id' => $requestId, 'type' => 'server_exception',
                    'message' => $exception->getMessage() ?: class_basename($exception),
                    'url' => $request->path(), 'method' => $request->method(), 'http_status' => $status,
                    'user_name' => $request->user()?->name ?? 'Guest', 'occurred_at' => now()->toDateTimeString(),
                    'context' => ['stack' => $exception::class.' in '.$exception->getFile().':'.$exception->getLine()."\n".$exception->getTraceAsString()],
                ]);
            } catch (Throwable $reportingException) {
                logger()->warning('JANETA error notification gagal diproses.', ['request_id' => $requestId, 'error' => $reportingException->getMessage()]);
            }
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (Throwable $exception, Request $request) {
            if ($exception instanceof AuthenticationException || $exception instanceof ValidationException) return null;
            if ($request->is('api/*') || $request->expectsJson()) {
                if ($exception instanceof ScraperException || $exception instanceof NotFoundHttpException) return null;
                $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
                if ($status < 500) return null;
                $requestId = $request->attributes->get('request_id') ?: (string) \Illuminate\Support\Str::uuid();
                return response()->json(['success' => false, 'request_id' => $requestId, 'error' => ['code' => 'server_error', 'message' => 'Terjadi kesalahan internal pada server.']], $status)->header('X-Request-ID', $requestId);
            }
            $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
            $requestId = $request->attributes->get('request_id') ?: (string) \Illuminate\Support\Str::uuid();
            return response()->view('errors.generic', [
                'message' => $status >= 500 ? 'Terjadi kesalahan internal. Administrator telah menerima laporan otomatis.' : ($exception->getMessage() ?: 'Permintaan tidak dapat diproses.'),
                'status' => $status, 'requestId' => $requestId,
            ], $status)->header('X-Request-ID', $requestId);
        });

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'request_id' => $request->attributes->get('request_id'),
                'error' => [
                    'code' => 'validation_failed',
                    'message' => 'Data yang dikirim tidak valid.',
                    'details' => (object) $exception->errors(),
                ],
            ], 422)->header('X-Request-ID', (string) $request->attributes->get('request_id'));
        });

        $exceptions->render(function (ScraperException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $response = response()->json([
                'success' => false,
                'request_id' => $request->attributes->get('request_id'),
                'error' => [
                    'code' => $exception->errorCode(),
                    'message' => $exception->getMessage(),
                    'details' => (object) [],
                ],
            ], $exception->status())->header('X-Request-ID', (string) $request->attributes->get('request_id'));

            if ($exception instanceof OltBusyException) {
                $response->header('Retry-After', (string) $exception->retryAfter);
            }

            return $response;
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'request_id' => $request->attributes->get('request_id'),
                    'error' => [
                        'code' => 'not_found',
                        'message' => 'Resource tidak ditemukan.',
                        'details' => (object) [],
                    ],
                ], 404)->header('X-Request-ID', (string) $request->attributes->get('request_id'));
            }

            return null;
        });
    })->create();
