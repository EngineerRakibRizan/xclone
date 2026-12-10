<?php

namespace App\Ai\Persona;

use App\Models\User;

/**
 * How a profile types, as opposed to what it thinks.
 *
 * On any real timeline people differ in small, stubborn ways: one never
 * uses a capital letter, one ends every thought with three dots, one writes
 * a single line and one writes four. These habits are fixed per profile, so
 * a profile sounds like itself from one post to the next and unlike its
 * neighbours.
 *
 * They are general habits of informal writing, not copied from anyone's
 * posts, and no profile is modelled on a particular person.
 */
final class Habits
{
    /** habit => [choice => [share out of 100, instruction for the writer]] */
    private const CHOICES = [
        'casing' => [
            'standard' => [55, 'Normal capitals and punctuation.'],
            'lowercase' => [27, 'Types everything in lower case, including the first word and "i". Usually no full stop at the end.'],
            'loose' => [18, 'Capitals only where it matters. Light punctuation: commas rare, no full stop at the end of the post.'],
        ],
        'length' => [
            'terse' => [35, 'Short: usually one line, often under ten words.'],
            'medium' => [45, 'One or two sentences.'],
            'long' => [20, 'Tends to run on: two to four sentences, a thought and its reasons.'],
        ],
        'emoji' => [
            'never' => [58, 'Never uses emoji.'],
            'rare' => [30, 'An emoji now and then, at most one, and most posts have none.'],
            'often' => [12, 'Often ends a post with one emoji that fits the mood. Never more than two.'],
        ],
        'shorthand' => [
            'none' => [55, 'Writes words out in full.'],
            'some' => [35, 'Uses common shorthand now and then (in English: imo, tbh, ngl, rn, idk), or its everyday equivalent in the language of the post.'],
            'heavy' => [10, 'Leans on shorthand and clipped words (in English: imo, tbh, ngl, rn, bc, w/), or the everyday equivalent in the language of the post.'],
        ],
        'hashtags' => [
            'never' => [55, null],
            'sometimes' => [33, null],
            'often' => [12, null],
        ],
        'quirk' => [
            'none' => [28, null],
            'ellipsis' => [10, 'Trails off with three dots now and then...'],
            'dash' => [10, 'Likes a dash in the middle of a thought - like this.'],
            'rhetorical' => [10, 'Often makes the point as a rhetorical question.'],
            'dry' => [12, 'Dry, deadpan humour. Understates things.'],
            'emphasis' => [8, 'Puts ONE word in capitals for emphasis in some posts.'],
            'opener' => [10, 'Often starts mid-conversation, with an opener such as "ok so", "honestly", "look" or "funny how" (or the natural equivalent in the language of the post).'],
            'fragments' => [12, 'Writes in fragments. Drops the subject. Skips connecting words.'],
        ],
    ];

    /** How often a post gets a hashtag, out of 100, by habit. */
    private const HASHTAG_ODDS = ['never' => 0, 'sometimes' => 30, 'often' => 70];

    /**
     * The profile's habits: saved ones, or worked out from its id for
     * profiles created before habits existed.
     *
     * @return array<string, string>
     */
    public static function of(User $profile): array
    {
        $saved = $profile->ai_profile['habits'] ?? [];
        $habits = [];

        foreach (self::CHOICES as $habit => $choices) {
            $habits[$habit] = isset($choices[$saved[$habit] ?? '']) ? $saved[$habit]
                : Behaviour::weighted(array_map(fn ($choice) => $choice[0], $choices), crc32($habit.':'.($profile->id ?? $profile->username ?? '')));
        }

        return $habits;
    }

    /** Habits for a new profile. */
    public static function pick(): array
    {
        return array_map(fn ($choices) => Behaviour::weighted(array_map(fn ($choice) => $choice[0], $choices)), self::CHOICES);
    }

    /** The habits as instructions for the language model. */
    public static function describe(User $profile): string
    {
        $lines = [];

        foreach (self::of($profile) as $habit => $choice) {
            if ($text = self::CHOICES[$habit][$choice][1]) {
                $lines[] = $text;
            }
        }

        return implode(' ', $lines);
    }

    /** Whether this particular post should carry a hashtag. */
    public static function wantsHashtag(User $profile): bool
    {
        return random_int(1, 100) <= self::HASHTAG_ODDS[self::of($profile)['hashtags']];
    }

    /** How long this particular post should be, around the profile's usual length. */
    public static function lengthFor(User $profile): string
    {
        $usual = self::of($profile)['length'];
        // Mostly the usual length, sometimes one step off, as people vary.
        $roll = random_int(1, 100);
        $length = match (true) {
            $roll <= 70 => $usual,
            $usual === 'medium' => $roll <= 85 ? 'terse' : 'long',
            default => 'medium',
        };

        return ['terse' => 'Keep it to one short line.', 'medium' => 'One or two sentences.', 'long' => 'Two to four sentences.'][$length];
    }

    /** How a post is laid out, in the writer's words. */
    public const LAYOUTS = [
        'line' => 'Layout: one unbroken paragraph, no line breaks.',
        'break' => 'Layout: two parts with one blank line between them. The first line says the thing. The second is short and lands it: the turn, the catch, the punchline or the question. Each part is a line of its own, not a paragraph.',
        'list' => 'Layout: a short lead-in line, a blank line, then two or three lines that each start with "- " and run a few words. Nothing after the list.',
        'long' => 'Layout: two short paragraphs with one blank line between them, three to five sentences in all and under 380 characters. The first sets out the view, the second gives the reason or the catch.',
    ];

    /**
     * The layout for one post. Most posts are a single line; the rest break
     * the way posts do on any timeline, so a feed is not a wall of one shape.
     * A profile that writes at length gets the longer layouts more often.
     *
     * @param  bool  $reaction  the post reacts to a headline or a market move
     */
    public static function layoutFor(User $profile, bool $reaction = false, ?int $roll = null): string
    {
        $usual = self::of($profile)['length'];

        $odds = match (true) {
            $reaction => ['line' => 68, 'break' => 32],
            $usual === 'terse' => ['line' => 74, 'break' => 22, 'list' => 4],
            $usual === 'long' => ['line' => 40, 'break' => 24, 'list' => 10, 'long' => 26],
            default => ['line' => 60, 'break' => 24, 'list' => 7, 'long' => 9],
        };

        return Behaviour::weighted($odds, $roll);
    }

    /**
     * Applies the habits a fixed phrase can carry (casing and the final full
     * stop), for the built-in writer. Hashtags are left as they are.
     */
    public static function apply(string $text, User $profile): string
    {
        $casing = self::of($profile)['casing'];

        if ($casing === 'standard') {
            return $text;
        }

        [$body, $tags] = preg_match('/^(.*?)((?:\s+#\w+)*)$/us', $text, $m) ? [$m[1], $m[2]] : [$text, ''];
        $body = preg_replace('/\.$/u', '', rtrim($body));

        return ($casing === 'lowercase' ? mb_strtolower($body) : $body).$tags;
    }
}
