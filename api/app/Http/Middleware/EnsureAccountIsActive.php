<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Tenancy\CurrentNetwork;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // A token is only good on the network its account belongs to. A
        // platform administrator's token is not a member's token at all.
        if ($user && (! $user instanceof User || $user->network_id !== app(CurrentNetwork::class)->id())) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user?->isSuspended()) {
            return response()->json(['message' => 'This account is suspended.'], 403);
        }

        return $next($request);
    }
}
