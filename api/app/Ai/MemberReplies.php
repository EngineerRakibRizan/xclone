<?php

namespace App\Ai;

use App\Models\Network;
use App\Platform\Settings;
use App\Tenancy\NetworkScope;
use Illuminate\Support\Facades\Cache;

/**
 * How automated profiles answer members' posts: which posts they answer,
 * how many replies one post gets, and how soon the first one arrives. Set
 * once for every network, and changed per network where wanted.
 *
 * Posts about the business itself, and questions about trust, withdrawals
 * and refunds, are left to the business's team whatever is set here.
 */
class MemberReplies
{
    /** Every post, only posts with a question in them, or none. */
    public const MODES = ['all', 'questions', 'off'];

    public const MAX_PER_POST = 5;

    /** Minutes within which the first reply arrives. */
    public const FIRST_WITHIN = [2, 10, 30, 60];

    /** @return array{mode: string, per_post: int, first_within: int} */
    public static function platform(): array
    {
        return Cache::remember('member-replies:platform', 300, function () {
            $settings = app(Settings::class);

            return self::valid([
                'mode' => $settings->get('ai.replies.mode'),
                'per_post' => $settings->get('ai.replies.per_post'),
                'first_within' => $settings->get('ai.replies.first_within'),
            ], ['mode' => 'all', 'per_post' => max(1, min(self::MAX_PER_POST, (int) config('ai.planner.max_ai_replies_per_post', 3))), 'first_within' => 10]);
        });
    }

    /**
     * What one network has set for itself. A missing value follows the
     * setting for every network.
     *
     * @return array{mode?: string, per_post?: int, first_within?: int}
     */
    public static function overrides(int $networkId): array
    {
        return self::all()[$networkId] ?? [];
    }

    /** @return array{mode: string, per_post: int, first_within: int} */
    public static function for(?int $networkId): array
    {
        return [...self::platform(), ...($networkId ? self::overrides($networkId) : [])];
    }

    public static function forget(): void
    {
        Cache::forget('member-replies:platform');
        Cache::forget('member-replies:networks');
    }

    /**
     * The most profile replies a member's post may get, as SQL over
     * `posts`: no replies where answering is off, none to a post without a
     * question where only questions are answered.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    public static function capSql(): array
    {
        $default = self::platform();
        $own = self::all();

        // One "when" per network that has its own setting; Postgres needs at least one.
        $pick = function (string $field, string $cast) use ($default, $own): array {
            if ($own === []) {
                return ["?{$cast}", [$default[$field]]];
            }

            $sql = 'case posts.network_id';
            $bindings = [];
            foreach ($own as $id => $set) {
                $sql .= " when ? then ?{$cast}";
                array_push($bindings, $id, $set[$field] ?? $default[$field]);
            }
            $bindings[] = $default[$field];

            return ["({$sql} else ?{$cast} end)", $bindings];
        };

        [$mode, $modeBindings] = $pick('mode', '::text');
        [$cap, $capBindings] = $pick('per_post', '::int');

        return [
            "(case when {$mode} = 'off' then 0"
            ." when {$mode} = 'questions' and strpos(coalesce(posts.body, ''), chr(63)) = 0 then 0"
            ." else {$cap} end)",
            [...$modeBindings, ...$modeBindings, ...$capBindings],
        ];
    }

    /** Should a profile answer this member's post at all? */
    public static function answers(?int $networkId, string $body): bool
    {
        $set = self::for($networkId);

        return match ($set['mode']) {
            'off' => false,
            'questions' => str_contains($body, '?'),
            default => true,
        } && $set['per_post'] > 0;
    }

    /** @return array<int, array{mode?: string, per_post?: int, first_within?: int}> */
    private static function all(): array
    {
        return Cache::remember('member-replies:networks', 300, fn () => Network::query()
            ->withoutGlobalScope(NetworkScope::class)->whereNotNull('ai_replies')->get(['id', 'ai_replies'])
            ->mapWithKeys(fn (Network $network) => [$network->id => self::valid((array) $network->ai_replies)])
            ->filter()->all());
    }

    /**
     * Keeps only well-formed values, falling back where given.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $fallback
     */
    private static function valid(array $values, array $fallback = []): array
    {
        $clean = [];

        if (in_array($values['mode'] ?? null, self::MODES, true)) {
            $clean['mode'] = $values['mode'];
        }
        if (is_numeric($values['per_post'] ?? null) && (int) $values['per_post'] >= 1 && (int) $values['per_post'] <= self::MAX_PER_POST) {
            $clean['per_post'] = (int) $values['per_post'];
        }
        if (in_array((int) ($values['first_within'] ?? 0), self::FIRST_WITHIN, true)) {
            $clean['first_within'] = (int) $values['first_within'];
        }

        return [...$fallback, ...$clean];
    }
}
