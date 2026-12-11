<?php

namespace App\Ai\Safety;

/**
 * Lines an automated profile must never post, whatever its instructions
 * say: results it never had ("I made good profits", "my withdrawal came
 * through") and promises nobody can make ("guaranteed returns",
 * "risk-free"). On a network about markets these read as endorsements from
 * real customers, and they are the shape investment fraud takes.
 */
class MoneyClaims
{
    /** Money words that turn "I made" into a claim about results. */
    private const RESULT = '(?:profits?|returns?|gains?|money|income|payouts?|\$|£|€|usd|dollars?|bucks|\d+\s*%|\d+k\b|\d[\d,.]*\s*(?:usd|dollars?))';

    public static function tell(string $text): ?string
    {
        $text = mb_strtolower(str_replace(['’', '‘'], "'", $text));

        // First-person results: "I made good profits", "I've earned 20%",
        // "I withdrew last week", "my withdrawal arrived".
        if (preg_match('/\bi(?:\'ve| have)?\s+(?:already\s+|just\s+|really\s+)?(?:made|earned|gained|pocketed|banked|profited|doubled|tripled)\b(?:\W+\w+){0,4}?\W+'.self::RESULT.'/u', $text)
            || preg_match('/\bi(?:\'ve| have)?\s+(?:already\s+|just\s+)?(?:withdrew|withdrawn|cashed\s+out|been\s+paid|got\s+paid)\b/u', $text)
            || preg_match('/\bmy\s+(?:profits?|returns?|gains?|payouts?|withdrawals?|earnings)\b/u', $text)) {
            return 'claims to have made or withdrawn money';
        }

        // Promises.
        if (preg_match('/\b(?:guaranteed?\s+(?:profits?|returns?|income|gains?|results?)|risk[\s-]?free|no\s+risk|zero\s+risk|can\'?t\s+lose|cannot\s+lose|100\s*%\s*(?:safe|sure|profit|guaranteed)|sure\s+(?:profit|thing|bet)|easy\s+money|free\s+money|get\s+rich)\b/u', $text)) {
            return 'promises returns or safety';
        }

        return null;
    }
}
