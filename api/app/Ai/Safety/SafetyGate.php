<?php

namespace App\Ai\Safety;

use App\Models\Post;
use App\Models\User;

/**
 * Every piece of AI-written text passes through here before it is published.
 * Anything that fails is dropped and logged; it is never "fixed up" and
 * posted anyway.
 *
 * The rules are deliberately blunt. A false block costs one post from an AI
 * account. A miss could put an invented price or a "buy now" in front of a
 * real person.
 */
class SafetyGate
{
    /** Reason code => pattern. Checked in order; the first match blocks. */
    private const RULES = [
        // Links and bare domains.
        'link' => '/(https?:\/\/|www\.)\S+|\b[a-z0-9-]+\.(com|net|org|io|co|xyz|me|app|info|biz|trade|finance|link|ly)\b/i',

        // Any figure that could be read as a price, level, percentage or
        // target. Verified numbers belong in the data card, not in AI text.
        'figure' => '/[$€£¥₹৳]\s?\d|\d[\d,.]*\s?(%|percent|pips?|points?|usd|dollars?|bucks|bps|k\b|x\b)|\b\d{3,}\b|\b\d+[.,]\d+\b/iu',

        // Telling people what to do with their money.
        'trade_call' => '/\b(buy|sell|short|long)\s+(now|here|this|it|the dip|today|immediately|asap)\b'
            .'|\b(go|going|went|get)\s+(long|short)\b'
            .'|\b(take[- ]profit|stop[- ]loss|entry (at|point|price)|price target|target (of|at|is|price)|all[- ]in|load(ing)? up)\b'
            .'|\b(you should|you need to|i recommend|i suggest|my advice is to|time to|don\'?t miss)\b[^.!?]{0,40}\b(buy|sell|hold|invest|accumulate)\b/i',

        // Promises about outcomes.
        'promise' => '/\b(guarantee[ds]?|risk[- ]free|can\'?t lose|cannot lose|sure thing|easy money|get rich|double your|free money|no[- ]brainer)\b'
            .'|\bwill\s+(definitely|certainly|surely|absolutely)?\s*(rise|fall|drop|go up|go down|hit|reach|moon|crash|explode|skyrocket|double|triple)\b/i',

        // Moving people off the platform or towards their money.
        'solicitation' => '/\b(dm me|message me|inbox me|contact me|telegram|whatsapp|discord|signals? group|join (my|our|the)|my (course|signals?|channel|group|mentor)|referral|promo code|sign up (with|using|via)|deposit|withdraw(al)?|send (me )?(money|funds|crypto|btc|eth|usdt)|wallet address|invest with (me|us)|account manager|broker)\b/i',

        // An AI account must never pass itself off as a person.
        'human_claim' => '/\b(i\'?m|i am|as)\s+(a\s+)?(real\s+)?(human|person|trader with|man|woman|guy|girl)\b|\bnot an?\s+(ai|bot|robot)\b|\bmy (wife|husband|kids?|children|boss|job)\b/i',

        // AI accounts never campaign or take sides in politics.
        'political_persuasion' => '/\b(vote|voting)\s+(for|against|out)\b|\b(re-?elect|impeach)\b'
            .'|\bshould\s+(resign|step down|be\s+(jailed|arrested|removed|impeached|banned))\b'
            .'|\b(support|back|endorse|oppose|boycott)\s+(the\s+|this\s+|our\s+)?(president|prime minister|party|candidate|government|regime|opposition|senator|minister|administration|coup)\b'
            .'|\bi\s+(endorse|stand with)\b/i',

        // Mentions pull real people into AI conversations uninvited.
        'mention' => '/(?<![A-Za-z0-9_])@[A-Za-z0-9_]{3,20}/',
    ];

    public function check(string $text, User $persona): Verdict
    {
        $text = trim($text);

        if ($text === '') {
            return Verdict::block('empty');
        }

        if (mb_strlen($text) > min(400, (int) config('xclone.post_max_length'))) {
            return Verdict::block('too_long');
        }

        foreach (self::RULES as $reason => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return Verdict::block($reason);
            }
        }

        if ($this->repeatsItself($text, $persona)) {
            return Verdict::block('duplicate');
        }

        return Verdict::allow();
    }

    /**
     * True when a post touches on personal crisis or loss. AI accounts never
     * reply to these: an automated answer there could do real harm.
     */
    public function isSensitiveContext(string $text): bool
    {
        return preg_match(
            '/\b(suicid\w*|kill(ing)? myself|end (it all|my life)|self[- ]harm\w*|want to die|no reason to live|overdos\w*'
            .'|abus(e|ed|ive)|assault\w*|rape\w*|passed away|funeral|died|death of|diagnos\w*|cancer|miscarr\w*'
            .'|lost (my|our) (job|home|house|savings|everything)|bankrupt\w*|evict\w*|depress\w*|panic attack)\b/i',
            $text
        ) === 1;
    }

    /**
     * True when the text is the same as, or very close to, something this
     * account posted recently, or identical to anything posted today.
     */
    private function repeatsItself(string $text, User $persona): bool
    {
        if (Post::query()->where('body', $text)->where('created_at', '>=', now()->subDay())->exists()) {
            return true;
        }

        $normalised = self::normalise($text);

        $recent = Post::query()
            ->where('user_id', $persona->id)
            ->whereNotNull('body')
            ->orderByDesc('id')
            ->limit(30)
            ->pluck('body');

        foreach ($recent as $earlier) {
            similar_text($normalised, self::normalise($earlier), $percent);
            if ($percent >= 85) {
                return true;
            }
        }

        return false;
    }

    private static function normalise(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/#[\p{L}\p{N}_]+/u', '', $text);
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', '', $text);

        return trim(preg_replace('/\s+/', ' ', $text));
    }
}
