<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only the administrators of the network the request is for. Runs after
 * `active`, which has already confirmed the account belongs to this network.
 */
class EnsureNetworkAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->role !== 'network_admin') {
            return response()->json(['message' => 'Only this community\'s administrators can do that.'], 403);
        }

        return $next($request);
    }
}
