<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified as LaravelEnsureEmailIsVerified;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailIsVerified extends LaravelEnsureEmailIsVerified
{
    /** @param Request $request */
    public function handle($request, Closure $next, $redirectToRoute = null): ?Response
    {
        if (! config('fortify.require_verified_email')) {
            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute);
    }
}
