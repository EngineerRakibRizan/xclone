<?php

namespace App\Networks;

use App\Models\Network;
use Illuminate\Support\Facades\Cache;

/**
 * Spots posts that are about the business running a network: ones that name
 * it, and ones from members asking whether it can be trusted or how money
 * comes back out.
 *
 * Automated profiles have never been anyone's customer, so they have nothing
 * true to say on those questions, for or against. They stay out, and the
 * post is put in front of the business's own team to answer as itself.
 */
class AboutTheBusiness
{
    /** What a member asks when the question is really "can I trust you with my money". */
    private const TRUST = [
        'legit', 'legitimate', 'scam', 'scams', 'scammer', 'scammers', 'scammed', 'fraud', 'fraudulent',
        'trustworthy', 'trusted', 'withdraw', 'withdrawal', 'withdrawals', 'withdrawing', 'payout', 'payouts',
        'refund', 'refunds', 'regulated', 'licensed', 'license', 'licence',
    ];

    /** One-word names too ordinary to treat as the business's name. */
    private const EVERYDAY = [
        'gold', 'silver', 'oil', 'forex', 'crypto', 'bitcoin', 'stocks', 'shares', 'markets', 'market', 'trading', 'trade',
        'traders', 'invest', 'investing', 'finance', 'money', 'business', 'economy', 'news', 'sports', 'football', 'tech',
        'technology', 'community', 'social', 'network', 'demo', 'test', 'main', 'default', 'global', 'world', 'daily', 'talk',
    ];

    /**
     * The names to look for, as the inside of a pattern both PHP and Postgres
     * read. One network's name, or every network's for a profile that is
     * shared by all of them. Null when there is no name to match.
     */
    public static function names(?int $networkId): ?string
    {
        $all = Cache::remember('business-names', 300, fn () => Network::query()->get(['id', 'name'])
            ->mapWithKeys(fn (Network $network) => [$network->id => self::nameAsPattern((string) $network->name)])
            ->filter()->all());

        $wanted = $networkId === null ? $all : array_intersect_key($all, [$networkId => true]);

        return $wanted === [] ? null : implode('|', array_unique($wanted));
    }

    public static function trustWords(): string
    {
        return implode('|', self::TRUST);
    }

    /** Does the text name the business (or, for a shared profile, any business here)? */
    public static function namesIt(string $text, ?int $networkId): bool
    {
        $names = self::names($networkId);

        return $names !== null && preg_match('/\b(?:'.$names.')\b/iu', $text) === 1;
    }

    /** Is this member's post one the business's own team should answer? */
    public static function isForTheTeam(string $text, ?int $networkId): bool
    {
        return self::namesIt($text, $networkId) || preg_match('/\b(?:'.self::trustWords().')\b/iu', $text) === 1;
    }

    /** The same checks for a database query. Postgres spells a word boundary \y. */
    public static function forPostgres(string $inside): string
    {
        return '\y(?:'.$inside.')\y';
    }

    /**
     * "CeraWealth" and "XYZ Trading" as written by a member in a hurry:
     * "cerawealth", "cera wealth", "xyz-trading".
     */
    private static function nameAsPattern(string $name): ?string
    {
        // Split at spaces, punctuation and the capitals inside a joined-up name.
        $words = preg_split('/[^\p{L}\p{N}]+|(?<=\p{Ll})(?=\p{Lu})/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // A one-word name that is also an everyday topic ("Gold", "Markets")
        // would silence the topic itself, so it is not matched.
        if (mb_strlen(implode('', $words)) < 3 || (count($words) === 1 && in_array(mb_strtolower($words[0]), self::EVERYDAY, true))) {
            return null;
        }

        return implode('[^[:alnum:]]*', array_map(fn (string $word) => preg_quote(mb_strtolower($word), '/'), $words));
    }
}
