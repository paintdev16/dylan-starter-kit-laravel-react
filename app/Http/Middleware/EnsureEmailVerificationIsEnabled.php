<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailVerificationIsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('verification.*', 'api.auth.verification.*')) {
            abort_unless(config('fortify.require_verified_email'), 404);
        }

        return $next($request);
    }
}
