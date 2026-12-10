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
 * Generated names come in two styles. "brand" invents handles such as
 * "Aurum Desk". "person" invents the kind of display name people pick on a
 * social network: a first name, a nickname, a short description ("Jimmy",
 * "reggie", "Night Shift Trader"). The platform owner may also supply names.
 *
 * Whatever the name, the account is created through User::createAi() and so
 * carries its mark as an automated profile, which nothing can remove. A
 * name never comes with a verification mark, and the person
 * style uses first names only, never a full name, so it cannot spell out a
 * real individual.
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

    public const NAME_STYLES = ['brand', 'person'];

    /** First names from many places, as a community's members would have. */
    private const FIRST_NAMES = [
        'Jimmy', 'Reggie', 'Maya', 'Omar', 'Lena', 'Tariq', 'Sofia', 'Kenji', 'Amara', 'Diego', 'Nadia', 'Felix',
        'Priya', 'Marcus', 'Elena', 'Yusuf', 'Chloe', 'Arjun', 'Zara', 'Mateo', 'Hana', 'Kwame', 'Ines', 'Viktor',
        'Aisha', 'Dmitri', 'Camila', 'Rohan', 'Freya', 'Hassan', 'Mei', 'Lucas', 'Fatima', 'Jonas', 'Leila', 'Andre',
        'Sana', 'Theo', 'Ananya', 'Pablo', 'Ingrid', 'Karim', 'Yuki', 'Emeka', 'Rosa', 'Stefan', 'Noor', 'Caleb',
        'Imran', 'Greta', 'Rafael', 'Mina', 'Tobias', 'Farah', 'Hugo', 'Sunita', 'Idris', 'Clara', 'Bao', 'Naomi',
        'Samir', 'Elsa', 'Javier', 'Tanvir', 'Alma', 'Kofi', 'Mira', 'Anton', 'Rima', 'Oscar', 'Salma', 'Dev',
        'Lars', 'Nia', 'Emil', 'Shreya', 'Rafi', 'Vera', 'Malik', 'Jun', 'Paula', 'Zain', 'Edith', 'Farid',
        'Tessa', 'Ravi', 'Nora', 'Ayaan', 'Luca', 'Sadia', 'Milan', 'Esme', 'Bilal', 'Tara', 'Nils', 'Mahir',
        'Carmen', 'Joel', 'Riya', 'Sami', 'Anika', 'Otto', 'Layla', 'Kiran', 'Marta', 'Adnan', 'Silas', 'Tina',
        'Bruno', 'Asha', 'Nico', 'Lubna', 'Ezra', 'Dalia', 'Wes', 'Parisa', 'Gus', 'Mona', 'Ilya', 'Ruby',
    ];

    /** Nicknames people go by. */
    private const NICKNAMES = [
        'Hurricane', 'Nomad', 'Maverick', 'Sunny', 'Pixel', 'Echo', 'Atlas', 'Rook', 'Sage', 'Blaze', 'Indie', 'Onyx',
        'Koda', 'Zen', 'Nova', 'Drift', 'Ember', 'Jinx', 'Moose', 'Ace', 'Birdie', 'Scout', 'Juno', 'Rebel',
        'Dusty', 'Lucky', 'Tiger', 'Sparrow', 'Ghost', 'Bandit', 'Pepper', 'Comet', 'Bear', 'Wolfie', 'Storm', 'Dash',
    ];

    /** interest slug => short self-descriptions, the way people caption themselves */
    private const DESCRIPTORS = [
        'gold-commodities' => ['Gold Chart Guy', 'Metals Nerd', 'Night Shift Trader', 'Bullion Watcher', 'Commodities Desk Alum', 'Weekend Gold Trader'],
        'forex' => ['FX Chart Guy', 'Pip Hunter', 'Macro Nerd', 'London Session Trader', 'Carry Trade Fan', 'Part-Time FX Trader'],
        'crypto' => ['On-Chain Nerd', 'Crypto Night Owl', 'Block Explorer Addict', 'Cycle Watcher', 'Wallet Tinkerer', 'Altcoin Sceptic'],
        'stocks' => ['Dividend Guy', 'Index Investor', 'Value Nerd', 'Earnings Season Fan', 'Small Cap Hunter', 'Long-Term Holder'],
        'football-sports' => ['Matchday Regular', 'Sunday League Captain', 'Terrace Voice', 'Set Piece Nerd', 'Away Days Fan', 'Five-a-Side Keeper'],
        'technology-ai' => ['Weekend Coder', 'Indie Dev', 'ML Tinkerer', 'Backend Person', 'Open Source Fan', 'Keyboard Nerd'],
        'business-economics' => ['Small Biz Owner', 'Startup Ops Person', 'Econ Nerd', 'Spreadsheet Person', 'Supply Chain Guy', 'Founder in Progress'],
        'breaking-news' => ['News Junkie', 'Headline Reader', 'Early Edition Fan', 'Radio News Listener'],
        'politics-world-news' => ['World News Reader', 'Policy Watcher', 'Map Nerd', 'Foreign Desk Fan'],
        'general-discussion' => ['Coffee Person', 'Night Owl', 'Daily Commuter', 'Rainy Day Reader', 'Tea Over Coffee', 'Balcony Gardener'],
        'entertainment' => ['Movie Buff', 'Series Binger', 'Box Office Nerd', 'Soundtrack Collector', 'Late Show Fan', 'Trailer Watcher'],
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
     * @param  string  $nameStyle  how generated names look: "brand" or "person"
     * @param  list<string>  $languages  BCP-47 codes to spread accounts across; empty means English
     * @return Collection<int, User>
     */
    public function create(int $count, array $interestSlugs = [], ?Network $network = null, array $names = [], string $nameStyle = 'brand', array $languages = []): Collection
    {
        $languages = array_values(array_filter($languages)) ?: ['en'];

        if (! in_array($nameStyle, self::NAME_STYLES, true)) {
            throw new InvalidArgumentException('The name style is "brand" or "person".');
        }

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

        DB::transaction(function () use ($total, $names, $nameStyle, $languages, $network, $interests, &$takenUsernames, &$takenNames, $created) {
            for ($i = 0; $i < $total; $i++) {
                $primary = $interests[$i % $interests->count()];
                $name = $names[$i] ?? ($nameStyle === 'person'
                    ? $this->personName($primary->slug, $takenNames)
                    : $this->uniqueName($primary->slug, $takenNames));
                $takenNames->put($name, true);
                // A generated person-style name gets a handle with a number
                // ("oscar_472"), which leaves the plain one for a real Oscar.
                $username = $this->uniqueUsername($name, $takenUsernames, numbered: ! isset($names[$i]) && $nameStyle === 'person');
                [$tone, $style] = self::VOICES[random_int(0, count(self::VOICES) - 1)];
                $language = $languages[$i % count($languages)];
                $role = Behaviour::pickRole();
                // Early birds, night owls and people who are always on.
                $activeHours = [random_int(8, 11), random_int(12, 15), random_int(16, 20)][random_int(0, 2)];
                $actionsPerDay = random_int(...Behaviour::pace($role));

                $account = User::createAi([
                    'name' => $name,
                    'username' => $username,
                    'bio' => $this->bio($primary->name, $tone),
                    'language' => $language,
                    'ai_profile' => [
                        'tone' => $tone,
                        'style' => $style,
                        'language' => $language,
                        'primary_interest' => $primary->slug,
                        // What it mostly does, and how it tends to see things.
                        'role' => $role,
                        'outlook' => Behaviour::pickOutlook(),
                        // How it types: casing, length, emoji, shorthand, hashtags and a quirk.
                        'habits' => Habits::pick(),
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

        // With a photo library switched on, new profiles get their picture straight away.
        if (app(\App\Platform\Settings::class)->get('ai.avatars.source') === 'library') {
            $library = app(\App\Ai\Avatars\AvatarLibrary::class);
            $created->each(fn (User $profile) => $library->assign($profile));
        }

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

    /**
     * A display name of the kind people choose: mostly a first name, now
     * and then lower-case, with an initial, a nickname or a short caption.
     * Always a first name alone, never a full name.
     */
    private function personName(string $interest, Collection &$taken): string
    {
        $pick = fn (array $from) => $from[random_int(0, count($from) - 1)];

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $first = $pick(self::FIRST_NAMES);
            $roll = random_int(1, 100);

            $name = match (true) {
                // Running out of plain names: an initial, then a number, keeps them apart.
                $attempt >= 40 => $first.' '.chr(random_int(65, 90)).' '.random_int(2, 99),
                $attempt >= 12 => $first.' '.chr(random_int(65, 90)),
                $roll <= 40 => $first,
                $roll <= 55 => mb_strtolower($first),
                $roll <= 72 => $first.' '.chr(random_int(65, 90)),
                $roll <= 86 => $pick(self::NICKNAMES),
                default => $pick(self::DESCRIPTORS[$interest] ?? self::DESCRIPTORS['general-discussion']),
            };

            // "omar" and "Omar" would read as the same account.
            if (! $taken->has($name) && ! $taken->has(mb_strtolower($name)) && ! $taken->has(ucfirst($name))) {
                $taken->put($name, true);

                return $name;
            }
        }

        $name = $pick(self::FIRST_NAMES).' '.random_int(100, 99999);
        $taken->put($name, true);

        return $name;
    }

    private function uniqueUsername(string $name, Collection &$taken, bool $numbered = false): string
    {
        // Str::ascii turns "Élodie" into "Elodie" and transliterates other scripts where it can.
        $base = mb_substr(preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(Str::ascii($name))), 0, 16);
        $base = trim($base, '_') ?: 'ai_account';
        $candidate = $numbered ? rtrim(mb_substr($base, 0, 15), '_').'_'.random_int(10, 999) : $base;

        while (strlen($candidate) < 3 || $taken->has($candidate) || in_array($candidate, config('xclone.reserved_usernames'), true)) {
            $candidate = rtrim(mb_substr($base, 0, 15), '_').'_'.random_int(10, 9999);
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

        // The profile itself says it is automated; the bio reads like anyone's.
        return $openers[random_int(0, count($openers) - 1)].' Not financial advice.';
    }
}
