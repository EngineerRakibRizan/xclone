<?php

namespace App\Http\Middleware;

use App\Models\PlatformAdmin;
use App\Tenancy\CurrentNetwork;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only the platform owner's staff. A network member's token, whatever their
 * role in their network, is refused here.
 */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        // Dashboard requests work across all networks.
        app(CurrentNetwork::class)->clear();

        if (! $request->user() instanceof PlatformAdmin) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return $next($request);
    }
}
