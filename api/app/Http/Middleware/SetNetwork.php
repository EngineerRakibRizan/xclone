<?php

namespace App\Http\Middleware;

use App\Models\Network;
use App\Tenancy\CurrentNetwork;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Works out which network a request is for and locks the request to it.
 *
 * The web app sends the subdomain it was reached on in the X-Network header.
 * The header only chooses which network to look at; it grants nothing. A
 * signed-in user's token is checked against the same network, so a token
 * from one network is refused on every other.
 */
class SetNetwork
{
    public function __construct(private CurrentNetwork $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Never start a request with a previous request's network.
        $this->current->clear();

        $slug = mb_strtolower(trim((string) $request->header('X-Network')));

        $network = preg_match('/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/', $slug) === 1
            ? Network::query()->where('slug', $slug)->first()
            : null;

        if (! $network) {
            return response()->json(['message' => 'This community does not exist.', 'code' => 'network_not_found'], 404);
        }

        if ($network->isSuspended()) {
            return response()->json(['message' => 'This community is currently unavailable.', 'code' => 'network_suspended'], 403);
        }

        $this->current->set($network);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->current->clear();
    }
}
