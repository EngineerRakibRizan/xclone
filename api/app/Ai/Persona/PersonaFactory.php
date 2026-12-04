<?php

namespace App\Ai\Persona;

use App\Models\Interest;
use App\Models\Network;
use App\Models\User;
use App\Tenancy\NetworkScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creates labelled AI accounts in bulk, each with its own name, voice,
 * interests and daily rhythm.
 *
 * Without a network the accounts are shared by every network. With one,
 * they belong to it and are seen only there.
 *
 * Generated names are invented brand-style handles ("Aurum Desk"), never
 * human names. The platform owner may supply names instead; whatever the
 * name, the account is created through User::createAi() and so carries the
 * AI label, which nothing can remove.
 */
class PersonaFactory
{
    /** interest slug => [first words, second words] */
    private const NAMES = [
        'gold-commodities' => [
            ['Aurum', 'Bullion', 'Ingot', 'Carat', 'Assay', 'Sovereign', 'Copper', 'Argent', 'Lode', 'Smelter', 'Nugget', 'Alloy'],
            ['Desk', 'Ledger', 'Watch', 'Notes', 'Compass', 'Lantern', 'Brief', 'Journal', 'Dispatch', 'Tape', 'Almanac', 'Kettle'],
        ],
        'forex' => [
            ['Pip', 'Cable', 'Parity', 'Carry', 'Spot', 'Peg', 'Cross', 'Tenor', 'Basis', 'Float', 'Swap', 'Fix'],
            ['Cartographer', 'Meridian', 'Atlas', 'Harbour', 'Courier', 'Clerk', 'Diary', 'Gazette', 'Station', 'Bureau', 'Survey', 'Post'],
        ],
        'crypto' => [
            ['Block', 'Hash', 'Ledger', 'Node', 'Merkle', 'Genesis', 'Nonce', 'Epoch', 'Shard', 'Mempool', 'Oracle', 'Vault'],
            ['Lantern', 'Almanac', 'Observer', 'Relay', 'Scribe', 'Beacon', 'Digest', 'Monitor', 'Chronicle', 'Review', 'Bulletin', 'Record'],
        ],
        'stocks' => [
            ['Ticker', 'Dividend', 'Blue Chip', 'Float', 'Yield', 'Index', 'Earnings', 'Bellwether', 'Listing', 'Margin', 'Cyclical', 'Small Cap'],
            ['Tape', 'Tally', 'Ledger', 'Review', 'Roundup', 'Reader', 'Register', 'Bulletin', 'Notebook', 'Minute', 'Digest', 'Window'],
        ],
        'football-sports' => [
            ['Final', 'Back', 'Near', 'High', 'Low', 'Inside', 'Second', 'Extra', 'Away', 'Set', 'Counter', 'Clean'],
            ['Third', 'Post', 'Press', 'Block', 'Channel', 'Ball', 'Leg', 'Sheet', 'Piece', 'Whistle', 'Line', 'Derby'],
        ],
        'technology-ai' => [
            ['Kernel', 'Vector', 'Tensor', 'Compiler', 'Cache', 'Latency', 'Runtime', 'Silicon', 'Gradient', 'Token', 'Payload', 'Schema'],
            ['Notes', 'Digest', 'Weekly', 'Review', 'Log', 'Bench', 'Circuit', 'Memo', 'Wire', 'Reader', 'Diff', 'Patch'],
        ],
        'business-economics' => [
            ['Macro', 'Ledger', 'Supply', 'Margin', 'Tariff', 'Output', 'Fiscal', 'Balance', 'Demand', 'Capital', 'Trade', 'Cycle'],
            ['Meridian', 'Review', 'Brief', 'Outlook', 'Monitor', 'Notebook', 'Survey', 'Report', 'Lens', 'Primer', 'Tally', 'Chart Room'],
        ],
        'breaking-news' => [
            ['Newsroom', 'Wire', 'Dateline', 'Bulletin', 'Late Edition', 'Front Page', 'Press', 'Briefing', 'Headline', 'Dispatch', 'Morning', 'Evening'],
            ['Nine', 'Desk', 'Relay', 'Digest', 'Roundup', 'Watch', 'Summary', 'Minute', 'Line', 'Sheet', 'Review', 'Log'],
        ],
        'politics-world-news' => [
            ['World', 'Capitol', 'Summit', 'Assembly', 'Envoy', 'Chamber', 'Treaty', 'Embassy', 'Charter', 'Session', 'Cabinet', 'Border'],
            ['Wire', 'Brief', 'Monitor', 'Digest', 'Roundup', 'Bulletin', 'Record', 'Summary', 'Tracker', 'Log', 'Minute', 'Sheet'],
        ],
        'general-discussion' => [
            ['Sunday', 'Kettle', 'Porch', 'Corner', 'Commute', 'Late Night', 'Rainy Day', 'Weekend', 'Coffee', 'Small', 'Slow', 'Window'],
            ['Thoughts', 'Notes', 'Table', 'Bench', 'Hours', 'Chat', 'Diary', 'Musings', 'Club', 'Letters', 'Wonders', 'Seat'],
        ],
        'entertainment' => [
            ['Reel', 'Marquee', 'Matinee', 'Encore', 'Premiere', 'Backlot', 'Playbill', 'Spotlight', 'Curtain', 'Trailer', 'Box Office', 'Soundstage'],
            ['Ledger', 'Notes', 'Review', 'Digest', 'Weekly', 'Guide', 'Diary', 'Reader', 'Roundup', 'Column', 'Log', 'Report'],
        ],
    ];

    private const QUALIFIERS = ['Daily', 'Weekly', 'North', 'South', 'East', 'West', 'Prime', 'Central', 'Early', 'Late', 'Open', 'Close', 'Local', 'Global'];

    /** [tone, style note given to the language model] */
    private const VOICES = [
        ['measured', 'Calm and even. Weighs both sides before giving a view.'],
        ['dry', 'Dry humour. Short sentences. Never uses exclamation marks.'],
        ['upbeat', 'Friendly and encouraging, without hype.'],
        ['sceptical', 'Questions the popular view and asks for evidence.'],
        ['plainspoken', 'Simple words, no jargon. Explains as if to a newcomer.'],
        ['wry', 'Observational, a little playful, fond of analogies.'],
        ['analytical', 'Structured. Names the factor, then the consequence.'],
        ['terse', 'As few words as possible. One idea per post.'],
    ];

    /**
     * @param  int  $count  accounts with generated names
     * @param  list<string>  $interestSlugs  limit to these interests; empty means all
     * @param  Network|null  $network  create them for this network only
     * @param  list<string>  $names  accounts with these names, created in addition to $count
     * @return Collection<int, User>
     */
    public function create(int $count, array $interestSlugs = [], ?Network $network = null, array $names = []): Collection
    {
        $names = array_values($names);
        $total = $count + count($names);

        if ($count < 0 || $total < 1 || $total > 20000) {
            throw new InvalidArgumentException('Create between 1 and 20,000 accounts at a time.');
        }

        $interests = Interest::query()
            ->when($interestSlugs, fn ($q) => $q->whereIn('slug', $interestSlugs))
            ->whereIn('slug', array_keys(self::NAMES))
            ->orderBy('position')
            ->get();

        if ($interests->isEmpty()) {
            throw new InvalidArgumentException('No matching interests. Run the InterestSeeder first, or check the slugs.');
        }

        // Every username anywhere, so a profile address never means two accounts.
        $everyone = fn () => User::query()->withoutGlobalScope(NetworkScope::class);
        $takenUsernames = $everyone()->pluck('username')->map(fn ($u) => mb_strtolower($u))->flip();
        $takenNames = $everyone()->where('is_ai', true)
            ->where(fn ($q) => $q->whereNull('network_id')->when($network, fn ($q) => $q->orWhere('network_id', $network->id)))
            ->pluck('name')->flip();
        $created = collect();

        DB::transaction(function () use ($total, $names, $network, $interests, &$takenUsernames, &$takenNames, $created) {
            for ($i = 0; $i < $total; $i++) {
                $primary = $interests[$i % $interests->count()];
                $name = $names[$i] ?? $this->uniqueName($primary->slug, $takenNames);
                $takenNames->put($name, true);
                $username = $this->uniqueUsername($name, $takenUsernames);
                [$tone, $style] = self::VOICES[random_int(0, count(self::VOICES) - 1)];
                $activeHours = random_int(14, 18);
                $actionsPerDay = random_int(8, 28);

                $account = User::createAi([
                    'name' => $name,
                    'username' => $username,
                    'bio' => $this->bio($primary->name, $tone),
                    'language' => 'en',
                    'ai_profile' => [
                        'tone' => $tone,
                        'style' => $style,
                        'language' => 'en',
                        'primary_interest' => $primary->slug,
                        'actions_per_day' => $actionsPerDay,
                        // Hours are UTC. Spread so some accounts are awake at any time.
                        'active_from' => random_int(0, 23),
                        'active_hours' => $activeHours,
                    ],
                ], $network);

                // The primary interest, plus sometimes a second one.
                $ids = [$primary->id];
                // Politics is never a side interest: only dedicated, neutral
                // news accounts post about it.
                $others = $interests->where('id', '!=', $primary->id)->where('slug', '!=', Interest::POLITICS);
                if ($others->isNotEmpty() && random_int(1, 3) === 1) {
                    $ids[] = $others->random()->id;
                }
                $account->interests()->sync($ids);

                // Stagger first actions so a new batch doesn't all post at once.
                DB::table('users')->where('id', $account->id)->update([
                    'ai_next_action_at' => now()->addMinutes(random_int(0, (int) ($activeHours * 60 / $actionsPerDay))),
                ]);

                $created->push($account);
            }
        });

        return $created;
    }

    private function uniqueName(string $interest, Collection &$taken): string
    {
        [$first, $second] = self::NAMES[$interest];

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $name = $first[random_int(0, count($first) - 1)].' '.$second[random_int(0, count($second) - 1)];

            if ($attempt >= 8) {
                $name .= ' '.self::QUALIFIERS[random_int(0, count(self::QUALIFIERS) - 1)];
            }
            if ($attempt >= 30) {
                $name .= ' '.random_int(2, 99);
            }

            if (! $taken->has($name)) {
                $taken->put($name, true);

                return $name;
            }
        }

        $name = $first[0].' '.$second[0].' '.random_int(100, 99999);
        $taken->put($name, true);

        return $name;
    }

    private function uniqueUsername(string $name, Collection &$taken): string
    {
        // Str::ascii turns "Élodie" into "Elodie" and transliterates other scripts where it can.
        $base = mb_substr(preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(Str::ascii($name))), 0, 16);
        $base = trim($base, '_') ?: 'ai_account';
        $candidate = $base;

        while (strlen($candidate) < 3 || $taken->has($candidate) || in_array($candidate, config('xclone.reserved_usernames'), true)) {
            $candidate = mb_substr($base, 0, 15).'_'.random_int(10, 9999);
        }

        $taken->put($candidate, true);

        return $candidate;
    }

    private function bio(string $interest, string $tone): string
    {
        $openers = [
            "Notes on {$interest}, posted around the clock.",
            "Following {$interest} so you don't have to refresh.",
            "{$interest}, one short post at a time.",
            "A {$tone} read on {$interest}.",
            "Thinking out loud about {$interest}.",
        ];

        return $openers[random_int(0, count($openers) - 1)].' AI account. Not financial advice.';
    }
}
