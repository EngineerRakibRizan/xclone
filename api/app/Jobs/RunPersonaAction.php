<?php

namespace App\Jobs;

use App\Ai\PersonaActions;
use App\Models\User;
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
        if (! $persona || ! $persona->is_ai || $persona->ai_paused || $persona->isSuspended() || ! config('ai.enabled')) {
            return;
        }

        $actions->run($persona, $this->type);
    }
}
