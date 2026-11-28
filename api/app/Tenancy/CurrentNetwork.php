<?php

namespace App\Tenancy;

use App\Models\Network;
use Illuminate\Support\Facades\DB;

/**
 * The network the current web request is for.
 *
 * Set by the SetNetwork middleware and cleared when the request ends. While
 * it is set, User and Post queries only see shared rows and this network's
 * rows (NetworkScope), and PostgreSQL enforces the same thing underneath
 * (row-level security).
 *
 * Console commands, queue workers and the AI engine run with no network set,
 * because they work across all networks.
 */
class CurrentNetwork
{
    private ?Network $network = null;

    public function set(?Network $network): void
    {
        $this->network = $network;

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("select set_config('app.network_scope', ?, false)", [$network ? (string) $network->id : '']);
        }
    }

    public function clear(): void
    {
        $this->set(null);
    }

    public function get(): ?Network
    {
        return $this->network;
    }

    public function id(): ?int
    {
        return $this->network?->id;
    }

    /**
     * Run something as if a request for this network were in progress.
     * Used by tests and by code that needs a network's view of the data.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(?Network $network, callable $callback): mixed
    {
        $previous = $this->network;
        $this->set($network);

        try {
            return $callback();
        } finally {
            $this->set($previous);
        }
    }
}
