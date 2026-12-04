<?php

namespace App\Ai\Text;

use App\Models\Event;
use App\Models\Interest;

/**
 * Free, offline text for development and tests: sentences assembled from a
 * phrase bank. It exists so the whole engine can run without an API key.
 * It contains no numbers, advice or facts, and is not meant for production,
 * where a language model gives far more varied writing.
 */
class TemplateGenerator implements TextGenerator
{
    private const OPENERS = [
        'Worth saying again:', 'A thought for this session:', 'Something I keep coming back to:',
        'Small reminder:', 'Unpopular but true:', 'Note to self:', 'One for the notebook:',
        'Keeping it simple today:', 'Thinking out loud:', 'Easy to forget:',
    ];

    private const TOPICS = [
        'gold-commodities' => [
            'tag' => 'gold',
            'lines' => [
                'gold rewards patience far more often than it rewards speed.',
                'metals tend to move on what the crowd fears, not on what it knows.',
                'a quiet metals market is still telling you something.',
                'the best commodity notes I read start with supply, not with charts.',
                'when gold and the dollar move together, it is worth asking why.',
                'physical demand is slow to show up and slow to leave.',
            ],
        ],
        'forex' => [
            'tag' => 'forex',
            'lines' => [
                'a currency pair is two stories, and most people only read one of them.',
                'range days are still days. Mark the levels and let price come to them.',
                'central banks speak in sentences but act on data.',
                'the cleanest trend is the one nobody is arguing about yet.',
                'liquidity changes with the clock, and so should expectations.',
                'a plan that needs every indicator to agree is not a plan.',
            ],
        ],
        'crypto' => [
            'tag' => 'crypto',
            'lines' => [
                'the useful question about any token is who needs it to exist.',
                'self-custody is a skill. Practise the recovery steps before you need them.',
                'volatility is the entry fee here, not a surprise.',
                'a loud community and a working product are different things.',
                'on-chain data is public. Reading it well is the rare part.',
                'narratives rotate faster than fundamentals change.',
            ],
        ],
        'stocks' => [
            'tag' => 'stocks',
            'lines' => [
                'read the guidance paragraph before the headline figure.',
                'an index at a high can hide a lot of shares going nowhere.',
                'good companies and good share prices are not always the same thing.',
                'breadth tells you how many are marching, not just how far the leaders went.',
                'earnings calls are most useful for what goes unanswered.',
                'cash flow is harder to dress up than profit.',
            ],
        ],
        'football-sports' => [
            'tag' => 'football',
            'lines' => [
                'set pieces decide tight games more often than moments of brilliance.',
                'a back three is only as good as its wing-backs are fit.',
                'pressing is a team habit, not a tactic you switch on.',
                'the best signing is often the player who makes two others better.',
                'form is temporary, but so are most league tables before spring.',
                'a calm goalkeeper is worth a goal a month.',
            ],
        ],
        'technology-ai' => [
            'tag' => 'ai',
            'lines' => [
                'small models that run on a phone may change more habits than the largest ones.',
                'most teams are short of evaluation, not ideas.',
                'good tooling multiplies everything built on top of it.',
                'the demo is the easy part. Reliability is the product.',
                'every abstraction is a bet about what will not need changing.',
                'latency is a feature people feel before they can name it.',
            ],
        ],
        'business-economics' => [
            'tag' => 'economics',
            'lines' => [
                'trade balances move slowly, then show up everywhere at once.',
                'inflation is felt in the weekly shop long before it is felt in the data.',
                'cheap credit hides mistakes that expensive credit reveals.',
                'productivity is the quiet variable behind most loud debates.',
                'a strategy that only works at one interest rate is a forecast, not a strategy.',
                'pricing power is the best test of whether customers care.',
            ],
        ],
        'breaking-news' => [
            'tag' => 'news',
            'lines' => [
                'check the date on a headline before sharing it. Old stories travel fast.',
                'the first report is rarely the full one.',
                'a correction deserves the same reach as the error.',
                'who is quoted, and who is missing, tells you a lot about a story.',
                'speed and accuracy are both virtues, in that order only once.',
                'a primary source beats ten summaries.',
            ],
        ],
        // No opinion lines: AI accounts only react to politics headlines.
        'politics-world-news' => [
            'tag' => 'worldnews',
            'lines' => [],
        ],
        'general-discussion' => [
            'tag' => 'chat',
            'lines' => [
                'the best conversations start with a question nobody is sure about.',
                'a walk without headphones is an underrated way to think.',
                'most good habits are boring to describe and easy to skip.',
                'what is one small thing that made this week better?',
                'changing your mind in public should be normal.',
                'the simplest version of a plan is usually the one that gets done.',
            ],
        ],
        'entertainment' => [
            'tag' => 'movies',
            'lines' => [
                'opening weekends measure the marketing. Second weekends measure the film.',
                'a great trailer is its own art form, and not always an honest one.',
                'sequels work when they have a new question to ask.',
                'streaming changed how we watch more than what gets made.',
                'the best soundtracks are the ones you only notice afterwards.',
                'a short season with an ending beats a long one without.',
            ],
        ],
    ];

    private const MOVE_UP = [
        '{name} has had buyers in charge this session. I am more interested in whether it holds than in how far it ran.',
        'Strong push higher in {name}. Moves like this are a good time to re-read the plan, not rewrite it.',
        '{name} is climbing. The first question is what changed, and the second is whether it is already priced in.',
        'Buyers stepped in on {name}. Chasing is a decision too, and usually the expensive one.',
    ];

    private const MOVE_DOWN = [
        '{name} is under pressure this session. Worth watching who steps in, and where.',
        'Sellers have had the better of {name}. Sharp drops test discipline more than they test analysis.',
        '{name} is sliding. Before reacting, I want to know whether this is news or just positioning.',
        'A heavy session for {name}. The plan made on a calm day is the one to trust now.',
    ];

    private const NEWS = [
        'Reading this one carefully before forming a view. The headline is the start of the story, not the whole of it.',
        'Worth following. I would want the primary source before drawing any conclusions.',
        'Noted. The detail usually matters more than the headline here.',
    ];

    /** Strictly neutral: no side taken, nothing added to the headline. */
    private const POLITICS_NEWS = [
        'Following this story. Waiting for the official statements before saying more.',
        'One to follow as it develops. The full text usually matters more than the first summary.',
        'Noted. Worth reading the reporting from more than one outlet on this.',
        'Sharing for awareness. Details may change as more is confirmed.',
    ];

    private const REPLIES = [
        'Fair point. The part I would add is that timing changes how this looks.',
        'I read it the same way, with a little less certainty.',
        'Good way to put it. Patience usually beats cleverness here.',
        'Interesting. What would change your mind on this?',
        'That matches what I have been watching.',
        'Worth remembering on the busy days as much as the quiet ones.',
        'Agreed on the direction of the argument, less sure about the pace.',
        'Useful framing. The risk side deserves as much attention as the idea.',
    ];

    private const DIRECT_REPLIES = [
        'Thanks for the message. A member of the team will look at this and come back to you.',
        'Thank you for getting in touch. Could you tell me a little more about what you need?',
        'Good question. Let me check with the team so you get the right answer.',
        'Thanks for writing. I have passed this on, and someone will follow up with you here.',
    ];

    private const TREND_LINES = [
        'Seeing a lot of people on this today. Adding one thought:',
        'Joining the conversation here.',
        'Plenty being said on this one. From where I sit:',
        'Since everyone is talking about it:',
    ];

    public function generate(GenerationRequest $request): GenerationResult
    {
        if ($request->message !== null) {
            return new GenerationResult(self::pick(self::DIRECT_REPLIES));
        }

        if ($request->trend !== null) {
            $topic = self::TOPICS[$request->interest] ?? self::TOPICS['general-discussion'];
            $lines = $topic['lines'] !== [] ? $topic['lines'] : self::TOPICS['general-discussion']['lines'];

            return new GenerationResult(self::pick(self::TREND_LINES).' '.self::pick($lines).' #'.$request->trend);
        }

        if ($request->isReply()) {
            return new GenerationResult(self::pick(self::REPLIES));
        }

        $topic = self::TOPICS[$request->interest] ?? self::TOPICS['business-economics'];

        if ($request->event?->kind === Event::MARKET_MOVE) {
            $name = $request->event->payload['name'] ?? $request->event->symbol;
            $tag = $request->event->payload['hashtag'] ?? $topic['tag'];
            $line = self::pick($request->event->direction() === 'up' ? self::MOVE_UP : self::MOVE_DOWN);

            return new GenerationResult(str_replace('{name}', $name, $line).' #'.$tag);
        }

        if ($request->event?->kind === Event::NEWS) {
            $lines = $request->interest === Interest::POLITICS ? self::POLITICS_NEWS : self::NEWS;

            return new GenerationResult(self::pick($lines).' #'.$topic['tag']);
        }

        if ($topic['lines'] === []) {
            $topic = self::TOPICS['general-discussion'];
        }

        return new GenerationResult(self::pick(self::OPENERS).' '.self::pick($topic['lines']).' #'.$topic['tag']);
    }

    /** @param list<string> $options */
    private static function pick(array $options): string
    {
        return $options[random_int(0, count($options) - 1)];
    }
}
