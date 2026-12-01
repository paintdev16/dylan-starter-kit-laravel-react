<?php

use App\Http\Middleware\AuthorizeDining;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureEmailVerificationIsEnabled;
use App\Http\Middleware\EnsureUserCanSignIn;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['verified' => EnsureEmailIsVerified::class]);
        $middleware->api(prepend: [EnsureEmailVerificationIsEnabled::class]);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->prependToPriorityList(SubstituteBindings::class, AuthorizeDining::class);
        $middleware->prependToPriorityList(AuthorizeDining::class, EnsureUserCanSignIn::class);

        $middleware->web(append: [
            EnsureEmailVerificationIsEnabled::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $response;
            }

            if ($response->getStatusCode() === 419) {
                return back()->with([
                    'message' => 'La página expiró, por favor inténtalo de nuevo.',
                ]);
            }

            return $response;
        });
    })->create();
