<?php

namespace App\Ai;

use App\Ai\Cost\CostGovernor;
use App\Jobs\RunPersonaAction;
use App\Models\Network;
use App\Models\User;
use App\Platform\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Runs once a minute. Wakes the AI accounts that are due, picks one action
 * for each, and schedules when each will wake again. The actions themselves
 * run on the queue so slow text generation never holds up the planner.
 */
class Planner
{
    public function __construct(private CostGovernor $governor) {}

    /**
     * @return array{enabled: bool, woken: int, actions: array<string, int>}
     */
    public function tick(?int $limit = null, bool $sync = false): array
    {
        $summary = ['enabled' => app(Settings::class)->engineEnabled(), 'woken' => 0, 'actions' => []];

        if (! $summary['enabled']) {
            return $summary;
        }

        // Two planners at once would wake the same accounts twice.
        $lock = Cache::lock('ai:planner:tick', 50);
        if (! $lock->get()) {
            return $summary;
        }

        try {
            $now = now();
            // A suspended network's own AI accounts are not woken.
            $silent = Network::query()->where('status', '!=', Network::ACTIVE)->pluck('id');
            $due = User::query()
                ->where('is_ai', true)
                ->where('ai_paused', false)
                ->whereNull('suspended_at')
                ->when($silent->isNotEmpty(), fn ($q) => $q->where(fn ($q) => $q->whereNull('network_id')->orWhereNotIn('network_id', $silent)))
                ->where(fn ($q) => $q->whereNull('ai_next_action_at')->orWhere('ai_next_action_at', '<=', $now))
                ->orderByRaw('ai_next_action_at asc nulls first')
                ->limit($limit ?? (int) config('ai.planner.max_actions_per_tick'))
                ->get();

            // Out of budget: accounts stay active, but stop writing.
            $canWrite = $this->governor->hasBudget();

            // Networks paying with their own key are not held back by it.
            $payingTheirOwn = Network::query()->whereIn('id', $due->pluck('network_id')->filter()->unique())->get()
                ->filter(fn (Network $network) => $network->usesOwnAiKey())->pluck('id')->flip();

            foreach ($due as $persona) {
                $type = $this->chooseAction($canWrite || ($persona->network_id && $payingTheirOwn->has($persona->network_id)));

                DB::table('users')->where('id', $persona->id)->update([
                    'ai_next_action_at' => self::nextActionAt($persona->ai_profile ?? [], $now),
                ]);

                // Spread the minute's actions across the minute, so activity
                // arrives every few seconds and not in one burst.
                $sync
                    ? RunPersonaAction::dispatchSync($persona->id, $type)
                    : RunPersonaAction::dispatch($persona->id, $type)->delay($now->copy()->addSeconds(random_int(0, 55)));

                $summary['woken']++;
                $summary['actions'][$type] = ($summary['actions'][$type] ?? 0) + 1;
            }
        } finally {
            $lock->release();
        }

        return $summary;
    }

    private function chooseAction(bool $canWrite): string
    {
        $weights = config('ai.planner.weights');

        if (! $canWrite) {
            unset($weights['post'], $weights['reply']);
        }

        $roll = random_int(1, max(1, array_sum($weights)));
        foreach ($weights as $type => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $type;
            }
        }

        return 'like';
    }

    /**
     * The next wake-up: roughly evenly spaced through the account's active
     * hours, with jitter so activity doesn't look mechanical, and pushed to
     * the start of the next active window if it would land outside it.
     *
     * @param  array<string, mixed>  $profile
     */
    public static function nextActionAt(array $profile, Carbon $now): Carbon
    {
        $perDay = max(1, (int) ($profile['actions_per_day'] ?? 12));
        $activeHours = min(24, max(1, (int) ($profile['active_hours'] ?? 16)));
        $activeFrom = ((int) ($profile['active_from'] ?? 6)) % 24;

        $gapMinutes = $activeHours * 60 / $perDay;
        $next = $now->copy()->addSeconds((int) round($gapMinutes * 60 * (random_int(50, 150) / 100)));

        if ($activeHours < 24) {
            $hour = (int) $next->copy()->utc()->format('G');
            $hoursIntoWindow = ($hour - $activeFrom + 24) % 24;

            if ($hoursIntoWindow >= $activeHours) {
                $next = $next->copy()->utc()->startOfHour()
                    ->addHours(24 - $hoursIntoWindow)
                    ->addMinutes(random_int(0, 40));
            }
        }

        return $next;
    }
}
