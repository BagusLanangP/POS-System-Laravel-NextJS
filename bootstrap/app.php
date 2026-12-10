<?php

use App\Http\Middleware\EnsureOutletAccess;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*')
            ? null
            : route('login'));

        // Di produksi aplikasi berada di belakang proxy (Railway), jadi skema HTTPS
        // dan IP klien dibaca dari header X-Forwarded-*.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'outlet.access' => EnsureOutletAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Exception domain (App\Exceptions\DomainException) merender dirinya sendiri.
        // Callback ini menerima exception yang sudah disiapkan Laravel:
        // AuthorizationException → 403, ModelNotFoundException → 404.
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($exception instanceof HttpResponseException) {
                return $exception->getResponse();
            }

            if ($exception instanceof AuthenticationException) {
                return response()->json([
                    'data' => null,
                    'meta' => null,
                    'message' => 'Unauthenticated.',
                    'error' => [
                        'code' => 'UNAUTHENTICATED',
                    ],
                ], 401);
            }

            if ($exception instanceof ValidationException) {
                return response()->json([
                    'data' => null,
                    'meta' => null,
                    'message' => 'Validation failed.',
                    'error' => [
                        'code' => 'VALIDATION_ERROR',
                        'errors' => $exception->errors(),
                    ],
                ], 422);
            }

            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            $code = match (true) {
                $status === 403 => 'FORBIDDEN',
                $status === 404 => 'NOT_FOUND',
                $status === 405 => 'METHOD_NOT_ALLOWED',
                $status === 422 => 'VALIDATION_ERROR',
                $status === 429 => 'TOO_MANY_REQUESTS',
                $status >= 500 => 'INTERNAL_ERROR',
                default => 'HTTP_ERROR',
            };

            $message = match (true) {
                // Pesan bawaan 404 menyebut nama class model, jangan dibocorkan.
                $status === 404 => 'Resource not found.',
                // Pesan error 500 bisa berisi detail internal (SQL, path).
                $status >= 500 && ! config('app.debug') => 'Server error.',
                default => $exception->getMessage() ?: 'An error occurred.',
            };

            $headers = $exception instanceof HttpExceptionInterface
                ? $exception->getHeaders()
                : [];

            return response()->json([
                'data' => null,
                'meta' => null,
                'message' => $message,
                'error' => [
                    'code' => $code,
                ],
            ], $status, $headers);
        });
    })->create();
