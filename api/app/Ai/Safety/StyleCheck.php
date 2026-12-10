<?php

namespace App\Ai\Safety;

use App\Ai\Persona\Habits;
use App\Models\User;

/**
 * Catches text that reads as written by a company or a machine, so it can be
 * written again before anyone sees it.
 *
 * Language models fall back on the same words and shapes: "delve", "in
 * today's fast-paced world", cheerful exclamation marks, a row of CamelCase
 * hashtags, a long dash in every sentence. People typing a quick post almost
 * never do. This is a list of those tells, checked on every draft.
 */
final class StyleCheck
{
    /** Words and phrases that give a draft away (English). */
    private const PHRASES = [
        'delve', 'tapestry', 'ever-evolving', 'ever evolving', 'ever-changing', 'fast-paced', "in today's", 'in the world of', 'in the realm of',
        'game-changer', 'game changer', 'testament to', "it's important to", 'it is important to', "it's worth noting", 'it is worth noting',
        'worth remembering that', "let's dive", 'dive into', 'deep dive', 'navigate the', 'navigating the', 'unlock the', 'harness the', 'seamless',
        'pivotal', 'foster', 'elevate your', 'embark', 'excited to', 'exciting to', 'thrilled', 'fascinating', 'wonderful', 'moreover', 'furthermore',
        'in conclusion', 'stay tuned', 'what are your thoughts', 'share your thoughts', 'let me know', 'feel free', 'happy to help', 'as an ai',
        'language model', 'all of you', 'everyone!', 'folks', 'enjoy the game', 'enjoy the match', 'have a great', 'keep learning', 'stay curious',
        'stay informed', 'the beauty of', 'something special about', 'something magical about', 'nothing quite like', 'endlessly', 'brings people together',
        'a reminder that', 'continues to evolve', 'rapidly evolving', 'plays a crucial role', 'plays a key role', 'when it comes to', 'at the end of the day,',
        'we process', 'we analyse', 'we analyze', 'our analysis', 'my analysis shows', 'data suggests', 'key takeaway', 'takeaways',
    ];

    /**
     * @return string|null what gave the draft away, in a few words, or null when it reads fine
     */
    public static function tell(string $text, User $persona): ?string
    {
        $lower = mb_strtolower($text);

        foreach (self::PHRASES as $phrase) {
            if (str_contains($lower, $phrase)) {
                return 'the phrase "'.$phrase.'"';
            }
        }

        if (substr_count($text, '!') > 1) {
            return 'more than one exclamation mark';
        }

        if (str_contains($text, '—') || str_contains($text, '–')) {
            return 'a long dash';
        }

        preg_match_all('/#[\p{L}\p{N}_]+/u', $text, $tags);
        if (count($tags[0]) > 1) {
            return 'more than one hashtag';
        }
        // #TheBeautifulGame, #ArtificialIntelligenceNews: three or more words run together.
        foreach ($tags[0] as $tag) {
            if (preg_match_all('/\p{Lu}\p{Ll}+/u', $tag) >= 3) {
                return 'a slogan hashtag';
            }
        }

        $emoji = preg_match_all('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $text);
        if ($emoji > 2 || ($emoji > 0 && Habits::of($persona)['emoji'] === 'never')) {
            return 'emoji this account does not use';
        }

        // "Parameter scaling: ... Inference latency: ..." reads as a slide, not a post.
        if (preg_match_all('/(^|[.!?]\s+)\p{Lu}[\p{L} ]{2,28}: /u', $text) >= 2) {
            return 'labelled points, like a slide';
        }

        if (preg_match('/^(as an? |here\'s |here is |in summary|overall,)/i', $text) || preg_match('/^["“].*["”]$/us', $text)) {
            return 'an opening people do not use in a quick post';
        }

        // One break, or a short list, is how people lay a post out. Markdown,
        // numbered points and paragraph after paragraph are how documents are.
        $text = str_replace("\r", '', $text);
        if (preg_match('/\*\*|__|^#{1,6} |^\s*[•*] /mu', $text)) {
            return 'markdown or bullet symbols';
        }
        if (preg_match_all('/^\s*\d+[.)] /mu', $text) >= 2) {
            return 'numbered points';
        }
        if (preg_match_all('/^- /mu', $text) > 4 || substr_count(preg_replace('/\n{2,}/', "\n\n", $text), "\n\n") > 2 || preg_match('/\n{3,}/', $text)) {
            return 'a layout with too many parts for a post';
        }

        return null;
    }
}
