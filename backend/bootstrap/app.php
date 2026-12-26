<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum', 'active']])
    ->withMiddleware(function (Middleware $middleware): void {
        // Cookie-based sessions for the React app on a stateful domain (see SANCTUM_STATEFUL_DOMAINS).
        // API guests should receive JSON 401 responses, not redirect to a missing login route.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('login'));

        $middleware->statefulApi();
        $middleware->throttleApi();

        $middleware->alias([
            'role' => EnsureRole::class,
            'active' => EnsureAccountIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*', 'sanctum/*') || $request->expectsJson(),
        );

        // Too many requests: always the documented shape, with retry_after.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                $seconds = (int) ($e->getHeaders()['Retry-After'] ?? 60);

                return response()->json([
                    'message' => "Too many attempts. Try again in {$seconds} seconds.",
                    'retry_after' => $seconds,
                ], 429, $e->getHeaders());
            }
        });

        // A file bigger than the server accepts is answered like any other file validation error.
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'The file is too large to upload.',
                    'errors' => ['file' => ['The file must be 5 MB or smaller.']],
                ], 422);
            }
        });

        // Never reveal model names or internal details in a 404.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Not found.'], 404);
            }
        });

        // A bad or expired email-verification link sends the person back to the app, not to a JSON error.
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if ($request->routeIs('verification.verify')) {
                return redirect(rtrim(config('recruitai.frontend_url'), '/').'/login?verified=expired');
            }
        });
    })->create();