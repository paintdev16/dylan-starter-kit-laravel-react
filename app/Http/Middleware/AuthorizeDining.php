<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Dining\DiningAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeDining
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && DiningAccess::allows($user, ...$permissions), 403);

        return $next($request);
    }
}
