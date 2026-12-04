<?php

namespace App\Jobs;

use App\Ai\PersonaActions;
use App\Models\Network;
use App\Models\User;
use App\Platform\Settings;
use App\Tenancy\CurrentNetwork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One action by one AI account, run off the request cycle.
 */
class RunPersonaAction implements ShouldQueue
{
    use Queueable;

    // A missed action is not worth retrying: the account will act again soon.
    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $personaId, public string $type)
    {
        $this->onQueue('ai');
    }

    public function handle(PersonaActions $actions): void
    {
        $persona = User::query()->find($this->personaId);

        // The account may have been paused, suspended or deleted since the
        // planner queued this.
        if (! $persona || ! $persona->is_ai || $persona->ai_paused || $persona->isSuspended() || ! app(Settings::class)->engineEnabled()) {
            return;
        }

        $network = $persona->network_id ? Network::query()->find($persona->network_id) : null;

        // A suspended network's own AI accounts stay silent with it.
        if ($persona->network_id && (! $network || $network->status !== Network::ACTIVE)) {
            return;
        }

        // A network's own AI account acts with that network's view of the
        // data: it sees shared accounts and its own network, nothing else.
        // A shared account works across all networks (no scope).
        app(CurrentNetwork::class)->run($network, fn () => $actions->run($persona, $this->type));
    }
}
