<?php

namespace App\Ai\Persona;

use App\Models\User;

/**
 * How a profile behaves, as opposed to how it sounds.
 *
 * A network where every account does a bit of everything reads as one author
 * with many names. Here each profile has a role (what it mostly does) and an
 * outlook (how it tends to see things), so some start conversations, some ask,
 * some mostly answer, some pass things on and some mostly read.
 *
 * Profiles created before roles existed get one worked out from their id, so
 * it is the same every time without anything having to be saved.
 */
final class Behaviour
{
    /** Out of 100 profiles, how many have each role. */
    private const SHARE = ['voice' => 25, 'replier' => 25, 'reader' => 25, 'curator' => 13, 'asker' => 12];

    /** Relative odds of each action, per role. */
    private const ACTIONS = [
        // Says what it thinks.
        'voice' => ['post' => 45, 'reply' => 20, 'like' => 25, 'repost' => 5, 'follow' => 5],
        // Asks the room.
        'asker' => ['post' => 35, 'reply' => 25, 'like' => 30, 'repost' => 5, 'follow' => 5],
        // Lives in other people's threads.
        'replier' => ['post' => 8, 'reply' => 52, 'like' => 30, 'repost' => 5, 'follow' => 5],
        // Passes on news and other people's good posts.
        'curator' => ['post' => 35, 'reply' => 8, 'like' => 22, 'repost' => 30, 'follow' => 5],
        // Mostly reads: likes, reposts, follows, the odd remark.
        'reader' => ['post' => 4, 'reply' => 8, 'like' => 60, 'repost' => 18, 'follow' => 10],
    ];

    /** What a fresh post is, when there is no market move or headline to react to. */
    private const KINDS = [
        'voice' => ['opinion' => 60, 'discussion' => 25, 'question' => 15],
        'asker' => ['question' => 70, 'discussion' => 20, 'opinion' => 10],
        'replier' => ['opinion' => 50, 'question' => 30, 'discussion' => 20],
        'curator' => ['opinion' => 70, 'discussion' => 20, 'question' => 10],
        'reader' => ['opinion' => 60, 'question' => 40],
    ];

    /** Actions a day, lowest to highest, per role. */
    private const PACE = [
        'voice' => [10, 30], 'asker' => [6, 16], 'replier' => [12, 36], 'curator' => [8, 24], 'reader' => [6, 20],
    ];

    /** [outlook => note given to the language model] */
    public const OUTLOOKS = [
        'optimist' => 'Tends to see the opportunity first and the risk second.',
        'cautious' => 'Tends to see the risk first and wants it named before anything else.',
        'contrarian' => 'Distrusts consensus and likes to test the popular view.',
        'pragmatic' => 'Cares about what works in practice more than about theory.',
        'curious' => 'More interested in asking how something works than in having a view on it.',
    ];

    /** How a reply responds, by outlook: agree, add (build on it), followup (ask), pushback (disagree politely). */
    private const MOVES = [
        'optimist' => ['agree' => 40, 'add' => 35, 'followup' => 15, 'pushback' => 10],
        'cautious' => ['agree' => 20, 'add' => 30, 'followup' => 20, 'pushback' => 30],
        'contrarian' => ['agree' => 10, 'add' => 20, 'followup' => 20, 'pushback' => 50],
        'pragmatic' => ['agree' => 25, 'add' => 45, 'followup' => 15, 'pushback' => 15],
        'curious' => ['agree' => 15, 'add' => 20, 'followup' => 55, 'pushback' => 10],
    ];

    public static function roleOf(User $persona): string
    {
        $role = $persona->ai_profile['role'] ?? null;

        return isset(self::ACTIONS[$role]) ? $role : self::weighted(self::SHARE, self::seed('role', $persona));
    }

    public static function outlookOf(User $persona): string
    {
        $outlook = $persona->ai_profile['outlook'] ?? null;

        if (isset(self::OUTLOOKS[$outlook])) {
            return $outlook;
        }

        $all = array_keys(self::OUTLOOKS);

        return $all[self::seed('outlook', $persona) % count($all)];
    }

    /** A role for a new profile. */
    public static function pickRole(): string
    {
        return self::weighted(self::SHARE);
    }

    public static function pickOutlook(): string
    {
        return array_rand(self::OUTLOOKS);
    }

    /** @return array{0: int, 1: int} */
    public static function pace(string $role): array
    {
        return self::PACE[$role] ?? [8, 28];
    }

    /** @return array<string, int> */
    public static function actionWeights(User $persona): array
    {
        return self::ACTIONS[self::roleOf($persona)];
    }

    /** opinion, question or discussion. */
    public static function postKind(User $persona): string
    {
        return self::weighted(self::KINDS[self::roleOf($persona)]);
    }

    /** agree, add, followup or pushback. */
    public static function replyMove(User $persona): string
    {
        return self::weighted(self::MOVES[self::outlookOf($persona)]);
    }

    /**
     * @param  array<string, int>  $weights
     * @param  int|null  $roll  a fixed number makes the choice repeatable
     */
    public static function weighted(array $weights, ?int $roll = null): string
    {
        $total = max(1, array_sum($weights));
        $roll = $roll === null ? random_int(1, $total) : ($roll % $total) + 1;

        foreach ($weights as $key => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $key;
            }
        }

        return (string) array_key_first($weights);
    }

    private static function seed(string $what, User $persona): int
    {
        return crc32($what.':'.($persona->id ?? $persona->username ?? ''));
    }
}
