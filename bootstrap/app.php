<?php

use App\Exceptions\UpstreamApiException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->statefulApi();

        // There is no login page to redirect to: API guests get the JSON 401, and anything
        // else goes back to the SPA's root.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // API requests always answer JSON errors, whatever Accept header they sent.
        $isApi = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $isApi($request));

        // Typed upstream failures: 502 by default, 503 when unconfigured, 429 when rate limited.
        $exceptions->render(function (UpstreamApiException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return response()->json(['error' => $e->publicMessage], $e->status());
        });

        // Guests on API routes: 401 in the shared error shape.
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return response()->json(['error' => 'Unauthenticated'], 401);
        });

        // Missing records: 404 "Not found" unless the controller supplied a message.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $message = match (true) {
                $e->getPrevious() instanceof ModelNotFoundException => 'Not found',
                $e->getMessage() !== '' => $e->getMessage(),
                default => 'Not found',
            };

            return response()->json(['error' => $message], 404);
        });

        // Validation: first message up front, per-field errors alongside.
        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $errors = $e->errors();
            $first = reset($errors);
            if (is_array($first)) {
                $first = reset($first);
            }
            $first = (string) $first;

            return response()->json(['error' => $first, 'errors' => $errors], 422);
        });

        // Other HTTP errors (403, 405, 419 CSRF, 429 throttle, ...) keep their status.
        // Anything else: opaque 500, never a stack trace or HTML error page.
        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $status = match (true) {
                $e instanceof AuthorizationException => 403,
                $e instanceof TokenMismatchException => 419,
                $e instanceof HttpExceptionInterface => $e->getStatusCode(),
                default => 500,
            };

            if ($status === 500) {
                return response()->json(['error' => 'Server error'], 500);
            }

            $message = $e->getMessage() !== ''
                ? $e->getMessage()
                : (SymfonyResponse::$statusTexts[$status] ?? 'Error');

            return response()->json(['error' => $message], $status);
        });
    })->create();
