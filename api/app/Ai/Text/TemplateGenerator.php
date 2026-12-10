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
    /** A way in, for a line that starts lower case. */
    private const OPENERS = [
        'Say it again:', 'Small reminder:', 'Unpopular but true:', 'Note to self:', 'Thinking out loud:',
        'Easy to forget:', 'ok so', 'Funny thing is,', 'Hot take maybe, but', 'Nobody asked, but',
    ];

    /** A short second line, set apart from the thought by a blank line. */
    private const CLOSERS = [
        'People forget that.', 'nobody wants to hear it though', 'Every single time.', 'That is the whole trick.',
        'and yet here we are', 'Not a popular view, I know.', 'Simple. Not easy.', 'Still true.', 'Worth repeating.',
        'funny how that works',
    ];

    private const TOPICS = [
        'gold-commodities' => [
            'questions' => [
                'What do you watch first when metals start moving: the dollar, yields or physical demand?',
                'Is gold still the place people hide when things get rough, or has that changed?',
                'Which commodity do you think gets the least attention for how much it matters?',
                'How do you tell a real shift in metals from a noisy week?',
                'What is one thing about commodities you wish you had understood sooner?',
            ],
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
            'questions' => [
                'Which session do you find easiest to read, and why?',
                'Do you plan around central bank days or stay out of the way?',
                'What is the most misleading habit new currency traders pick up?',
                'How do you decide a range is over and a trend has started?',
                'Which pair teaches the most to someone starting out?',
            ],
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
            'questions' => [
                'What would make you trust a new project: the team, the code or the users?',
                'Is self-custody realistic for most people yet?',
                'Which part of crypto do you think will still matter in ten years?',
                'How do you separate a real use case from a good story?',
                'What is the most common mistake you see newcomers make here?',
            ],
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
            'questions' => [
                'What do you read first in an earnings report?',
                'Is a rising index telling you much when only a few names are doing the lifting?',
                'Which matters more to you over the long run: the business or the valuation?',
                'How do you decide when a good company has become a crowded idea?',
                'What is one investing habit that took you too long to learn?',
            ],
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
            'questions' => [
                'Which matters more over a season: a great striker or a settled defence?',
                'What is the most underrated position on the pitch?',
                'Do managers get too much credit and too much blame?',
                'Which tactical trend do you think has run its course?',
                'What makes a derby feel different from every other fixture?',
            ],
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
            'questions' => [
                'Which everyday tool has quietly improved the most lately?',
                'What is one job you would happily hand to software, and one you never would?',
                'Do smaller, faster models matter more than bigger ones for most people?',
                'What is the most overhyped idea in tech right now?',
                'How do you decide whether a new tool is worth learning?',
            ],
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
            'questions' => [
                'What is the clearest sign to you that an economy is slowing?',
                'Which matters more for a small business right now: costs or demand?',
                'Do interest rates get too much of the blame, or not enough?',
                'What is one economic idea most people get backwards?',
                'How do you tell a lasting change from a temporary squeeze?',
            ],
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
            'questions' => [
                'How do you check a story before you share it?',
                'Which is worse: news that is late, or news that is wrong?',
                'Where do you go first when something big happens?',
                'What makes you trust one outlet over another?',
                'Do headlines tell you less than they used to?',
            ],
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
            'questions' => [],
            'tag' => 'worldnews',
            'lines' => [],
        ],
        'general-discussion' => [
            'questions' => [
                'What is one small habit that made your week better?',
                'What did you change your mind about recently?',
                'What is a skill you think everyone should learn early?',
                'What do you do when you need to think something through?',
                'What is the best advice you ignored at first?',
            ],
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
            'questions' => [
                'Which film deserved a bigger audience than it got?',
                'Do you finish a series you have stopped enjoying?',
                'What makes a sequel worth making?',
                'Which soundtrack do you still go back to?',
                'Is the cinema still the best way to see a film?',
            ],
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

    /** Reactions that add nothing to the headline they sit above. */
    private const NEWS = [
        'Reading this one properly before I say anything. The headline is never the whole story.',
        'Worth following. I want the primary source before drawing conclusions.',
        'Noted. The detail usually matters more than the headline here.',
        "Did not expect this one.\n\nWant to see how it looks once the dust settles.",
        'Big if it holds. Too early to say it does.',
        "Everyone will have a take by tonight.\n\nMost of them will age badly.",
        'not surprised, honestly. the signs were there',
        "Headline first, details later.\n\nThe details are where it gets interesting.",
        'This will get more attention than it deserves, or less. Never the right amount.',
        'Saving this to come back to when more is known.',
        'Interesting timing.',
        'ok this one I did not see coming',
    ];

    /** Strictly neutral: no side taken, nothing added to the headline. */
    private const POLITICS_NEWS = [
        'Following this story. Waiting for the official statements before saying more.',
        'One to follow as it develops. The full text usually matters more than the first summary.',
        'Noted. Worth reading the reporting from more than one outlet on this.',
        'Sharing for awareness. Details may change as more is confirmed.',
    ];

    /** Wrapped round a topic line to put it up for debate. {line} starts lower case, {Line} with a capital. */
    private const DISCUSSION = [
        'I keep hearing the opposite, but {line} Agree or disagree?',
        'Tell me if I have this wrong: {line}',
        "{Line}\n\nAgree or not?",
        "{Line}\n\nWhere would you push back?",
        'Might be alone on this, but {line}',
        "{Line}\n\nwho sees it differently?",
        'Curious whether this holds for others too: {line}',
        'Change my mind: {line}',
    ];

    /** A question about a headline, adding nothing to it. */
    private const NEWS_QUESTIONS = [
        'What do people make of this one? Curious how others read it.',
        'Does this change anything, or is it mostly noise?',
        'Who has read past the headline on this? What stood out?',
        'Genuine question: who does this actually affect?',
        'Is this as big as it sounds, or does it just sound big?',
        'what am I missing here?',
    ];

    /**
     * Replies, by how they respond: a short way in, then the point. Any
     * opening goes with any point, which gives a few hundred different replies.
     */
    private const REPLY_MOVES = [
        'agree' => [
            ['Agreed.', 'Same here.', 'Yes.', 'I read it the same way.', 'That matches what I have been watching.', 'Hard to argue with.', ''],
            [
                'It is the kind of thing that only looks obvious afterwards.',
                'It holds on the quiet days as much as the busy ones.',
                'The simple version is usually the right one here.',
                'I got to the same conclusion the slow way.',
                'It took me a while to see it that plainly.',
                'More people should say it this directly.',
                'The basics keep turning out to be the whole game.',
                'I would only add that it takes longer than people expect.',
            ],
        ],
        'add' => [
            ['Fair point.', 'Useful framing.', 'Building on that.', 'One more piece.', 'Worth adding something.', 'There is a second half to this.', ''],
            [
                'Timing changes how this looks.',
                'The risk side deserves as much attention as the idea.',
                'It depends a lot on how long you are prepared to wait.',
                'The exceptions are where most of the lessons are.',
                'The hard part is doing it consistently, not understanding it.',
                'The same habit that helps in calm periods can hurt in rushed ones.',
                'It looks different depending on where you started from.',
                'What people leave out is how boring the right approach usually is.',
            ],
        ],
        'followup' => [
            ['Interesting.', 'Curious about this.', 'Thinking about this one.', 'I had not looked at it that way.', 'Following this.', ''],
            [
                'What would change your mind on this?',
                'How did you come to that view?',
                'Does that hold in every case, or only most of the time?',
                'What would you watch for to know you were wrong?',
                'Where did you first notice it?',
                'Would you say the same to someone just starting out?',
                'Is that from experience or from reading around?',
                'What is the strongest argument against it?',
            ],
        ],
        'pushback' => [
            ['Not sure I agree.', 'I see it differently.', 'Respectfully, no.', 'Maybe.', 'I would question that.', 'Half agree.', 'Hm.'],
            [
                'It sounds right, but the exceptions are too common to ignore.',
                'The direction is fair, the confidence less so.',
                'I think this skips the hardest part.',
                'The first half I would question. The second half I am with you on.',
                'That has not been my reading. It feels true mostly in hindsight.',
                'The argument is fine, the pace it assumes is not.',
                'It works until conditions change, and they always do.',
                'I have seen the opposite hold just as often.',
            ],
        ],
        'answer' => [
            ['Good question.', 'Short answer from me.', 'My view.', 'I have thought about this a lot.', 'Depends who you ask.', 'Easy one for me.', ''],
            [
                'It comes down to patience more than anything clever.',
                'I start with whatever is simplest to check.',
                'The basics, done consistently. Everything else is detail.',
                'Probably the unglamorous answer: keep notes and read them back.',
                'The thing most people skip because it looks too obvious.',
                'Whichever option leaves room to be wrong.',
                'I would start by asking what could prove the usual answer wrong.',
                'The longer view usually settles it for me.',
            ],
        ],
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
        $result = $this->write($request);

        // A member of staff reads a drafted message, so that stays as written.
        return $request->message !== null ? $result : new GenerationResult(\App\Ai\Persona\Habits::apply($result->text, $request->persona));
    }

    private function write(GenerationRequest $request): GenerationResult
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
            if (isset(self::REPLY_MOVES[$request->move])) {
                [$starts, $points] = self::REPLY_MOVES[$request->move];

                return new GenerationResult(trim(self::pick($starts).' '.self::pick($points)));
            }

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
            $lines = match (true) {
                $request->interest === Interest::POLITICS => self::POLITICS_NEWS,
                $request->kind === 'question' => self::NEWS_QUESTIONS,
                default => self::NEWS,
            };

            // A hashtag on some reactions only, and always on the neutral politics lines.
            $tag = $request->interest === Interest::POLITICS || random_int(1, 100) <= 40 ? ' #'.$topic['tag'] : '';

            return new GenerationResult(self::pick($lines).$tag);
        }

        if ($topic['lines'] === []) {
            $topic = self::TOPICS['general-discussion'];
        }

        // Hashtags on some posts only, as on any real timeline.
        $tag = random_int(1, 100) <= 35 ? ' #'.$topic['tag'] : '';

        if ($request->kind === 'question' && ! empty($topic['questions'])) {
            return new GenerationResult(self::pick($topic['questions']).$tag);
        }

        if ($request->kind === 'discussion') {
            // A line that is already a question stands on its own.
            $line = self::pick($topic['lines']);

            return new GenerationResult((str_ends_with($line, '?')
                ? self::capital($line)
                : str_replace(['{line}', '{Line}'], [$line, self::capital($line)], self::pick(self::DISCUSSION))).$tag);
        }

        // Mostly just the thought. Sometimes a way in, sometimes a second
        // line set apart below it, as posts are laid out on any timeline.
        $line = self::pick($topic['lines']);
        $roll = random_int(1, 100);
        $text = match (true) {
            $roll <= 45 => self::capital($line),
            $roll <= 70 => self::pick(self::OPENERS).' '.$line,
            default => self::capital($line)."\n\n".self::pick(self::CLOSERS),
        };

        return new GenerationResult($text.$tag);
    }

    private static function capital(string $line): string
    {
        return mb_strtoupper(mb_substr($line, 0, 1)).mb_substr($line, 1);
    }

    /** @param list<string> $options */
    private static function pick(array $options): string
    {
        return $options[random_int(0, count($options) - 1)];
    }
}
