<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The operator console: this network's operators and administrators. Runs
 * after `active`, which has already confirmed the account belongs here.
 */
class EnsureOperator
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->user()?->role, ['operator', 'network_admin'], true)) {
            return response()->json(['message' => 'Only this community\'s operators can do that.'], 403);
        }

        return $next($request);
    }
}
