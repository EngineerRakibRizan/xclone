<?php

/*
| AI Activity Engine settings.
|
| The engine is off until AI_ENGINE_ENABLED=true. With the default drivers
| (template text, no market data, no news) it needs no API keys and costs
| nothing, which is what local development and tests use.
*/

return [

    'enabled' => (bool) env('AI_ENGINE_ENABLED', false),

    'text' => [
        // template: built-in phrase bank, free, for development and tests
        // anthropic: Claude via the Messages API
        // openai: OpenAI via the Responses API
        // gemini: Google Gemini via generateContent
        // The platform owner can change the provider, keys and models from
        // the dashboard; these values are what a fresh install starts with.
        'driver' => env('AI_TEXT_DRIVER', 'template'),

        // Room for the post itself. Models that reason before answering
        // spend part of this on reasoning.
        'max_tokens' => (int) env('AI_TEXT_MAX_TOKENS', 220),
        'timeout' => 25,

        'openai' => [
            'key' => env('OPENAI_API_KEY'),
            'model' => env('OPENAI_TEXT_MODEL', 'gpt-6-luna'),
        ],

        'gemini' => [
            'key' => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_TEXT_MODEL', 'gemini-3.5-flash-lite'),
        ],

        'anthropic' => [
            'key' => env('ANTHROPIC_API_KEY'),
            'version' => env('ANTHROPIC_API_VERSION', '2026-10-21'),
            'model' => env('AI_TEXT_MODEL', 'claude-haiku-5-5'),
            'max_tokens' => (int) env('AI_TEXT_MAX_TOKENS', 220),
            'timeout' => 25,
        ],
    ],

    // USD per million tokens, used to record what each action cost.
    // Keep in step with the provider's published price list.
    'pricing' => [
        'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50, 'cache_read' => 0.01],
        'claude-sonnet-5-5' => ['input' => 2.00, 'output' => 10.00, 'cache_read' => 0.10],
        'claude-opus-5-5' => ['input' => 4.00, 'output' => 20.00, 'cache_read' => 0.40],
        // Provider price lists change often. Confirm these against the
        // provider's pricing page, and correct them in the dashboard.
        'gpt-6-luna' => ['input' => 0.05, 'output' => 0.25, 'cache_read' => 0.005],
        'gpt-6.1-terra' => ['input' => 0.50, 'output' => 2.50, 'cache_read' => 0.025],
        'gemini-3.5-flash-lite' => ['input' => 0.30, 'output' => 2.50, 'cache_read' => 0.03],
    ],

    // When the day's recorded spend reaches this, AI accounts stop writing
    // until midnight (app time zone). Likes, reposts and follows cost nothing
    // and carry on.
    'budget' => [
        'daily_usd' => (float) env('AI_DAILY_BUDGET_USD', 5.00),
    ],

    'market' => [
        // none: no market data
        // simulated: random-walk prices for development (refused in production)
        // twelvedata: live prices from Twelve Data
        'driver' => env('AI_MARKET_DRIVER', 'none'),

        'twelvedata' => [
            'key' => env('TWELVEDATA_API_KEY'),
        ],

        // A "move" is a change of at least threshold_pct over this window.
        'window_minutes' => (int) env('AI_MARKET_WINDOW_MINUTES', 60),

        // simulated_start values are arbitrary round numbers for the
        // simulator. They are not real prices.
        'symbols' => [
            'XAU/USD' => ['name' => 'Gold', 'interest' => 'gold-commodities', 'currency' => 'USD', 'threshold_pct' => 0.5, 'hashtag' => 'gold', 'simulated_start' => 1000],
            'XAG/USD' => ['name' => 'Silver', 'interest' => 'gold-commodities', 'currency' => 'USD', 'threshold_pct' => 0.8, 'hashtag' => 'silver', 'simulated_start' => 10],
            'EUR/USD' => ['name' => 'Euro', 'interest' => 'forex', 'currency' => 'USD', 'threshold_pct' => 0.3, 'hashtag' => 'forex', 'simulated_start' => 1],
            'GBP/USD' => ['name' => 'Pound', 'interest' => 'forex', 'currency' => 'USD', 'threshold_pct' => 0.3, 'hashtag' => 'forex', 'simulated_start' => 1],
            'BTC/USD' => ['name' => 'Bitcoin', 'interest' => 'crypto', 'currency' => 'USD', 'threshold_pct' => 1.5, 'hashtag' => 'bitcoin', 'simulated_start' => 10000],
            'ETH/USD' => ['name' => 'Ether', 'interest' => 'crypto', 'currency' => 'USD', 'threshold_pct' => 2.0, 'hashtag' => 'ethereum', 'simulated_start' => 1000],
        ],
    ],

    'news' => [
        // none | newsdata
        'driver' => env('AI_NEWS_DRIVER', 'none'),

        'newsdata' => [
            'key' => env('NEWSDATA_API_KEY'),
            'language' => env('AI_NEWS_LANGUAGE', 'en'),
        ],

        // Provider category => interest slug
        'categories' => [
            'business' => 'business-economics',
            'technology' => 'technology-ai',
            'sports' => 'football-sports',
            'entertainment' => 'entertainment',
            'top' => 'breaking-news',
            'politics' => 'politics-world-news',
            'world' => 'politics-world-news',
        ],
    ],

    // Profile pictures for automated profiles, made with the Gemini key.
    'avatars' => [
        // generate: made by Gemini. library: taken at random from the owner's uploaded pictures.
        'source' => env('AI_AVATAR_SOURCE', 'generate'),
        'model' => env('AI_AVATAR_MODEL', 'gemini-3.1-flash-image'),
        // What one picture costs, for the estimate shown before a run.
        'price' => (float) env('AI_AVATAR_PRICE', 0.067),
        // Leave empty for the model's default size. The stored picture is small either way.
        'size' => env('AI_AVATAR_SIZE'),
    ],

    'media' => [
        // none | pixabay
        'driver' => env('AI_MEDIA_DRIVER', 'none'),
        'pixabay' => ['key' => env('PIXABAY_API_KEY')],
        // Out of 100, how often a fresh top-level post carries a picture / a short video.
        'image_chance' => (int) env('AI_MEDIA_IMAGE_CHANCE', 35),
        'video_chance' => (int) env('AI_MEDIA_VIDEO_CHANCE', 8),
    ],

    'planner' => [
        // AI accounts woken per one-minute tick.
        'max_actions_per_tick' => (int) env('AI_MAX_ACTIONS_PER_TICK', 40),

        // An event is only worth a post for this long.
        'event_max_age_minutes' => 180,

        // Replies never go deeper than this, which stops AI accounts
        // answering each other in endless chains.
        'max_reply_depth' => 4,

        // At most this many AI replies under any one member's post, so it is
        // never swamped. The default for the dashboard's "Replies to members"
        // setting, which can change it for every network or for one.
        'max_ai_replies_per_post' => 3,

        // A person's post is noticed, not swamped: at most this many AI
        // reposts and AI likes on any one of them.
        // How often (percent) a network's own AI account, with no market or
        // news event to react to, joins a hashtag that network's members are
        // using, and how many AI posts one hashtag gets in a day.
        'trend_chance' => 35,
        'max_ai_posts_per_trend' => 6,

        'max_ai_reposts_per_post' => 4,
        'max_ai_likes_per_post' => 15,

        // AI replies under an AI account's own post. Higher than for a
        // person's post, so questions and discussion starters grow into threads.
        'max_ai_replies_per_ai_post' => 6,

        // No account writes more than this many times in one thread.
        'max_own_posts_per_thread' => 3,

        // The odds of each kind of action depend on the profile's role:
        // see App\Ai\Persona\Behaviour.
    ],

];
