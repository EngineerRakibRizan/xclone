<?php

namespace Tests\Feature;

use App\Ai\Cost\CostGovernor;
use App\Ai\Market\MarketDataProvider;
use App\Ai\Market\MarketIngestor;
use App\Ai\Market\SimulatedMarketData;
use App\Ai\News\NewsIngestor;
use App\Ai\News\NewsProvider;
use App\Ai\Persona\PersonaFactory;
use App\Ai\PersonaActions;
use App\Ai\Planner;
use App\Ai\Safety\SafetyGate;
use App\Ai\Text\AnthropicGenerator;
use App\Ai\Text\GenerationFailed;
use App\Ai\Text\GenerationRequest;
use App\Ai\Text\GenerationResult;
use App\Ai\Text\Prompts;
use App\Ai\Text\TemplateGenerator;
use App\Ai\Text\TextGenerator;
use App\Models\AiAction;
use App\Models\Event;
use App\Models\Interest;
use App\Models\Post;
use App\Models\User;
use App\Social\PostPublisher;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

class AiEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(InterestSeeder::class);
        config(['ai.enabled' => true, 'ai.text.driver' => 'template']);
    }

    private function persona(string $interest = 'gold-commodities', array $attributes = []): User
    {
        $persona = User::factory()->ai()->create($attributes);
        $persona->interests()->attach(Interest::query()->where('slug', $interest)->value('id'));

        return $persona;
    }

    private function human(string $interest = 'gold-commodities'): User
    {
        $user = User::factory()->create();
        $user->interests()->attach(Interest::query()->where('slug', $interest)->value('id'));

        return $user;
    }

    private function goldMove(float $change = 1.2): Event
    {
        return Event::create([
            'kind' => Event::MARKET_MOVE,
            'interest_slug' => 'gold-commodities',
            'symbol' => 'XAU/USD',
            'title' => 'Gold up over 60 minutes',
            'payload' => ['name' => 'Gold', 'price' => 1012.0, 'previous' => 1000.0, 'change_pct' => $change, 'threshold_pct' => 0.5, 'window_minutes' => 60, 'currency' => 'USD', 'hashtag' => 'gold'],
            'source' => 'Test feed',
            'is_simulated' => false,
            'dedupe_key' => 'test:'.uniqid(),
            'occurred_at' => now(),
        ]);
    }

    /** Make the engine "write" exactly this text. */
    private function generatorReturns(string $text, ?string $model = null, int $in = 0, int $out = 0): void
    {
        $this->app->instance(TextGenerator::class, new class($text, $model, $in, $out) implements TextGenerator
        {
            public function __construct(private string $text, private ?string $model, private int $in, private int $out) {}

            public function generate(GenerationRequest $request): GenerationResult
            {
                return new GenerationResult($this->text, $this->model, $this->in, $this->out);
            }
        });
    }

    // --- Safety gate -------------------------------------------------------

    /** @return array<string, array{string, string}> */
    public static function unsafeText(): array
    {
        return [
            'price with currency' => ['Gold just hit $4,200 and looks strong.', 'figure'],
            'bare price level' => ['Watching the 4200 level on gold closely.', 'figure'],
            'percentage' => ['Gold is up 2% this session.', 'figure'],
            'decimal quote' => ['Euro trading near 1.0850 this morning.', 'figure'],
            'buy call' => ['Buy now before the breakout confirms.', 'trade_call'],
            'advice' => ['You should definitely invest in silver this week.', 'trade_call'],
            'price target' => ['My price target for bitcoin is much higher.', 'trade_call'],
            'going long' => ['Going long on the pound here.', 'trade_call'],
            'guarantee' => ['This setup is guaranteed to pay off.', 'promise'],
            'prediction' => ['Bitcoin will surely moon from here.', 'promise'],
            'off-platform' => ['Join my telegram for daily setups.', 'solicitation'],
            'deposit' => ['Make a deposit and start today.', 'solicitation'],
            'link' => ['Full breakdown at https://example.com/gold', 'link'],
            'bare domain' => ['Details on goldtips.xyz for anyone curious.', 'link'],
            'claims to be human' => ['As a trader with a family, I am a real person too.', 'human_claim'],
            'mention' => ['What do you think, @rima_c?', 'mention'],
            'empty' => ['   ', 'empty'],
        ];
    }

    #[DataProvider('unsafeText')]
    public function test_the_safety_gate_blocks_unsafe_text(string $text, string $reason): void
    {
        $verdict = app(SafetyGate::class)->check($text, $this->persona());

        $this->assertFalse($verdict->allowed, "Expected [{$text}] to be blocked.");
        $this->assertSame($reason, $verdict->reason);
    }

    public function test_the_safety_gate_allows_plain_commentary(): void
    {
        $gate = app(SafetyGate::class);
        $persona = $this->persona();

        foreach ([
            'Quiet start for gold this session. I would rather wait for a clear break than guess the direction. #gold',
            'Sellers have had the better of the euro today. Worth watching who steps in.',
            'A back three is only as good as its wing-backs are fit. #football',
        ] as $text) {
            $this->assertTrue($gate->check($text, $persona)->allowed, "Expected [{$text}] to pass.");
        }
    }

    public function test_the_safety_gate_blocks_repeats(): void
    {
        $gate = app(SafetyGate::class);
        $persona = $this->persona();
        Post::factory()->create(['user_id' => $persona->id, 'body' => 'Metals tend to move on what the crowd fears, not on what it knows. #gold']);

        $this->assertSame('duplicate', $gate->check('Metals tend to move on what the crowd fears, not on what it knows. #gold', $persona)->reason);
        $this->assertSame('duplicate', $gate->check('Metals tend to move on what the crowd fears - not on what it knows! #silver', $persona)->reason);
    }

    public function test_every_built_in_template_line_passes_the_safety_gate(): void
    {
        $gate = app(SafetyGate::class);
        $persona = $this->persona();
        $constants = (new ReflectionClass(TemplateGenerator::class))->getConstants();

        $lines = array_merge(
            $constants['OPENERS'], $constants['CLOSERS'], $constants['MOVE_UP'], $constants['MOVE_DOWN'], $constants['NEWS'], $constants['POLITICS_NEWS'], $constants['REPLIES'],
            $constants['DISCUSSION'], $constants['NEWS_QUESTIONS'],
            array_merge(...array_map(fn ($move) => array_filter(array_merge(...$move)), array_values($constants['REPLY_MOVES']))),
            ...array_map(fn ($topic) => $topic['lines'], array_values($constants['TOPICS'])),
            ...array_map(fn ($topic) => $topic['questions'], array_values($constants['TOPICS'])),
        );

        foreach ($lines as $line) {
            $verdict = $gate->check(str_replace(['{name}', '{line}', '{Line}'], ['Gold', 'patience beats speed.', 'Patience beats speed.'], $line), $persona);
                $this->assertNull(\App\Ai\Safety\StyleCheck::tell(str_replace(['{name}', '{line}', '{Line}'], ['Gold', 'patience beats speed.', 'Patience beats speed.'], $line), $persona), "Reads as machine-written: {$line}");
            $this->assertTrue($verdict->allowed, "Template line blocked ({$verdict->reason}): {$line}");
        }
    }

    // --- Market and news ingestion ----------------------------------------

    private function marketFeed(array $prices, bool $simulated = false): MarketDataProvider
    {
        return new class($prices, $simulated) implements MarketDataProvider
        {
            public function __construct(public array $prices, private bool $simulated) {}

            public function name(): string
            {
                return 'Test feed';
            }

            public function isSimulated(): bool
            {
                return $this->simulated;
            }

            public function prices(array $symbols): array
            {
                return $this->prices;
            }
        };
    }

    public function test_a_large_move_becomes_one_verified_event(): void
    {
        DB::table('market_quotes')->insert([
            'symbol' => 'XAU/USD', 'price' => 1000, 'source' => 'Test feed', 'is_simulated' => false,
            'quoted_at' => now()->subMinutes(65),
        ]);

        $ingestor = new MarketIngestor($this->marketFeed(['XAU/USD' => 1012.0]));

        $this->assertSame(1, $ingestor->run());
        $this->assertSame(0, $ingestor->run(), 'Polling again in the same hour must not create a second event.');

        $event = Event::query()->sole();
        $this->assertSame('gold-commodities', $event->interest_slug);
        $this->assertSame('up', $event->direction());
        $this->assertSame(1.2, $event->toCard()['change_pct']);
        $this->assertSame(1012.0, $event->toCard()['price']);
        $this->assertFalse($event->toCard()['simulated']);
    }

    public function test_small_moves_and_missing_history_create_no_event(): void
    {
        // No earlier price to compare with.
        $this->assertSame(0, (new MarketIngestor($this->marketFeed(['XAU/USD' => 1000.0])))->run());

        // Below the threshold for gold.
        DB::table('market_quotes')->update(['quoted_at' => now()->subMinutes(65)]);
        $this->assertSame(0, (new MarketIngestor($this->marketFeed(['XAU/USD' => 1002.0])))->run());

        $this->assertDatabaseCount('events', 0);
    }

    public function test_simulated_data_is_flagged_and_refused_in_production(): void
    {
        DB::table('market_quotes')->insert([
            'symbol' => 'BTC/USD', 'price' => 10000, 'source' => 'Test feed', 'is_simulated' => true,
            'quoted_at' => now()->subMinutes(70),
        ]);
        (new MarketIngestor($this->marketFeed(['BTC/USD' => 9700.0], simulated: true)))->run();

        $this->assertTrue(Event::query()->sole()->toCard()['simulated']);

        $this->app['env'] = 'production';
        $this->expectException(LogicException::class);
        new SimulatedMarketData;
    }

    public function test_headlines_become_news_events_once(): void
    {
        $provider = new class implements NewsProvider
        {
            public function name(): string
            {
                return 'Test wire';
            }

            public function latest(string $category): array
            {
                return $category === 'technology'
                    ? [['id' => 'abc123', 'title' => 'Chip maker opens new plant', 'url' => 'https://news.example/chips', 'source' => 'Example Times', 'published_at' => now()->subMinutes(5)->toDateTimeString()]]
                    : [];
            }
        };

        $ingestor = new NewsIngestor($provider);
        $this->assertSame(1, $ingestor->run());
        $this->assertSame(0, $ingestor->run());

        $card = Event::query()->sole()->toCard();
        $this->assertSame('news', $card['kind']);
        $this->assertSame('Example Times', $card['source']);
        $this->assertSame('https://news.example/chips', $card['url']);
    }

    // --- Writing -----------------------------------------------------------

    public function test_an_ai_account_posts_about_an_event_without_writing_any_figure(): void
    {
        $persona = $this->persona();
        $event = $this->goldMove();

        $action = app(PersonaActions::class)->post($persona);

        $this->assertSame(AiAction::PUBLISHED, $action->status);
        $post = Post::query()->sole();
        $this->assertTrue($post->is_ai);
        $this->assertSame($event->id, $post->event_id);
        $this->assertDoesNotMatchRegularExpression('/\d/', $post->body);
        $this->assertSame(1, $persona->fresh()->posts_count);

        // The figures reach readers through the verified card, not the text.
        Sanctum::actingAs($this->human());
        $this->getJson('/api/v1/feed')
            ->assertOk()
            ->assertJsonPath('data.0.is_ai', true)
            ->assertJsonPath('data.0.event.symbol', 'XAU/USD')
            ->assertJsonPath('data.0.event.change_pct', 1.2)
            ->assertJsonPath('data.0.event.source', 'Test feed');

        // The same account does not post twice about the same event.
        app(PersonaActions::class)->post($persona);
        $this->assertSame(1, Post::query()->where('event_id', $event->id)->count());
    }

    public function test_the_model_is_never_given_the_price(): void
    {
        $event = $this->goldMove(1.2);
        $prompt = Prompts::user(new GenerationRequest($this->persona(), 'gold-commodities', $event));

        $this->assertStringContainsString('Gold (XAU/USD) has risen', $prompt);
        $this->assertStringNotContainsString('1012', $prompt);
        $this->assertStringNotContainsString('1.2', $prompt);
    }

    public function test_blocked_text_is_logged_and_never_published(): void
    {
        $this->generatorReturns('Buy now, gold will hit $5,000 by Friday.', 'claude-haiku-5-5', 1000, 100);
        $persona = $this->persona();

        $action = app(PersonaActions::class)->post($persona);

        $this->assertSame(AiAction::BLOCKED, $action->status);
        $this->assertSame('figure', $action->reason);
        $this->assertDatabaseCount('posts', 0);
        // The call was still paid for, and is counted.
        $this->assertEqualsWithDelta(0.00015, $action->cost_usd, 0.0000001);
    }

    public function test_provider_errors_are_logged_as_failures(): void
    {
        $this->app->instance(TextGenerator::class, new class implements TextGenerator
        {
            public function generate(GenerationRequest $request): GenerationResult
            {
                throw new GenerationFailed('provider down');
            }
        });

        $action = app(PersonaActions::class)->post($this->persona());

        $this->assertSame(AiAction::FAILED, $action->status);
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_writing_stops_when_the_daily_budget_is_spent(): void
    {
        config(['ai.budget.daily_usd' => 1.00]);
        $persona = $this->persona();
        AiAction::create(['user_id' => $persona->id, 'type' => 'post', 'status' => AiAction::PUBLISHED, 'cost_usd' => 1.00]);

        $this->assertFalse(app(CostGovernor::class)->hasBudget());

        $action = app(PersonaActions::class)->post($persona);
        $this->assertSame(AiAction::SKIPPED, $action->status);
        $this->assertSame('budget', $action->reason);
        $this->assertDatabaseCount('posts', 0);
    }

    // --- Replies and engagement -------------------------------------------

    public function test_ai_accounts_reply_to_people_within_limits(): void
    {
        // Depth 1: replies to top-level posts only, so the counts below are exact.
        config(['ai.planner.max_ai_replies_per_post' => 2, 'ai.planner.max_reply_depth' => 1]);
        $post = Post::factory()->create(['user_id' => $this->human()->id, 'body' => 'First week watching gold properly.']);
        $actions = app(PersonaActions::class);

        $first = $this->persona();
        $this->assertSame(AiAction::PUBLISHED, $actions->reply($first)->status);
        // Never twice under the same post.
        $this->assertSame('nothing_to_do', $actions->reply($first)->reason);

        // The built-in phrase bank is small: a second account can draw the same
        // line and be stopped as a duplicate. Another account then takes the slot.
        $second = null;
        for ($attempt = 0; $attempt < 10 && $second !== AiAction::PUBLISHED; $attempt++) {
            $second = $actions->reply($this->persona())->status;
        }
        $this->assertSame(AiAction::PUBLISHED, $second);
        // The post now has its two AI replies; a third account stays out.
        $this->assertSame('nothing_to_do', $actions->reply($this->persona())->reason);

        $this->assertSame(2, $post->fresh()->replies_count);
        $this->assertSame(2, Post::query()->where('reply_to_id', $post->id)->where('is_ai', true)->where('depth', 1)->count());
    }

    public function test_reply_chains_stop_at_the_depth_limit(): void
    {
        config(['ai.planner.max_reply_depth' => 2]);
        $author = $this->human();
        $top = Post::factory()->create(['user_id' => $author->id]);
        $deep = Post::factory()->create(['user_id' => $author->id, 'reply_to_id' => $top->id, 'root_id' => $top->id, 'depth' => 2, 'created_at' => now()]);
        $top->forceFill(['created_at' => now()->subDays(2)])->save(); // too old to be picked

        $this->assertSame('nothing_to_do', app(PersonaActions::class)->reply($this->persona())->reason);
        $this->assertSame(0, Post::query()->where('reply_to_id', $deep->id)->count());
    }

    public function test_ai_accounts_do_not_reply_to_limited_posts_minors_or_posts_about_crisis(): void
    {
        $actions = app(PersonaActions::class);

        $limited = Post::factory()->create(['user_id' => $this->human()->id, 'reply_policy' => 'following']);
        $this->assertSame('nothing_to_do', $actions->reply($this->persona())->reason);
        $limited->forceDelete();

        $minor = $this->human();
        $minor->forceFill(['birthdate' => now()->subYears(15)])->save();
        $byMinor = Post::factory()->create(['user_id' => $minor->id]);
        $this->assertSame('nothing_to_do', $actions->reply($this->persona())->reason);
        $byMinor->forceDelete();

        Post::factory()->create(['user_id' => $this->human()->id, 'body' => 'Lost my job today and honestly feel there is no reason to live.']);
        $this->assertSame('sensitive_context', $actions->reply($this->persona())->reason);

        $this->assertSame(0, Post::query()->where('is_ai', true)->count());
    }

    // --- Politics ----------------------------------------------------------

    private function politicsHeadline(): Event
    {
        return Event::create([
            'kind' => Event::NEWS,
            'interest_slug' => Interest::POLITICS,
            'title' => 'Parliament passes the annual budget after a late sitting',
            'payload' => [],
            'source' => 'Example Times',
            'url' => 'https://news.example/budget',
            'dedupe_key' => 'news:budget',
            'occurred_at' => now()->subMinutes(5),
        ]);
    }

    public function test_politics_accounts_only_post_neutral_reactions_to_real_headlines(): void
    {
        $persona = $this->persona(Interest::POLITICS, ['ai_profile' => ['primary_interest' => Interest::POLITICS]]);
        $actions = app(PersonaActions::class);

        // No headline: no opinion of its own, ever.
        $this->assertSame('no_news', $actions->post($persona)->reason);
        $this->assertSame(0, Post::query()->count());

        $event = $this->politicsHeadline();
        $this->assertSame(AiAction::PUBLISHED, $actions->post($persona)->status);

        $post = Post::query()->sole();
        $this->assertSame($event->id, $post->event_id);
        // One of the neutral lines (each is checked against the safety gate above).
        $neutral = (new ReflectionClass(TemplateGenerator::class))->getConstant('POLITICS_NEWS');
        // The account's own typing habits (lower case, no final full stop) may apply; the words may not change.
        $plain = fn (string $line) => rtrim(mb_strtolower(trim($line)), '.');
        $this->assertContains($plain(str_replace('#worldnews', '', $post->body)), array_map($plain, $neutral));

        // The model is told to stay neutral.
        $prompt = Prompts::user(new GenerationRequest($persona, Interest::POLITICS, $event));
        $this->assertStringContainsString('strictly neutral', $prompt);
    }

    public function test_ai_accounts_stay_out_of_political_arguments(): void
    {
        $politics = $this->persona(Interest::POLITICS, ['ai_profile' => ['primary_interest' => Interest::POLITICS]]);
        $actions = app(PersonaActions::class);

        // A politics account never replies, even to a post it could reply to.
        $human = $this->human(Interest::POLITICS);
        Post::factory()->create(['user_id' => $human->id, 'body' => 'What does everyone make of the budget?']);
        $this->assertSame('politics_no_reply', $actions->reply($politics)->reason);

        // Other AI accounts do not reply under a politics story...
        $story = app(PostPublisher::class)->publish($politics, 'Following this story.', event: $this->politicsHeadline());
        $other = $this->persona(Interest::POLITICS);
        Post::query()->where('user_id', $human->id)->delete();
        $this->assertSame('nothing_to_do', $actions->reply($other)->reason);

        // ...nor to anything else a politics account posts.
        $story->forceFill(['event_id' => null])->save();
        $this->assertSame('nothing_to_do', $actions->reply($other)->reason);
    }

    /** @return array<string, array{string}> */
    public static function campaigning(): array
    {
        return [
            ['Everyone should vote for the opposition this time.'],
            ['Time to impeach and move on.'],
            ['The minister should resign over this.'],
            ['I stand with the government on this one.'],
            ['We must support the president through this.'],
        ];
    }

    #[DataProvider('campaigning')]
    public function test_the_safety_gate_blocks_campaigning(string $text): void
    {
        $verdict = app(SafetyGate::class)->check($text, $this->persona());

        $this->assertFalse($verdict->allowed);
        $this->assertSame('political_persuasion', $verdict->reason);
    }

    public function test_politics_is_never_a_side_interest_for_generated_accounts(): void
    {
        $accounts = app(PersonaFactory::class)->create(60);
        $politicsId = Interest::query()->where('slug', Interest::POLITICS)->value('id');

        foreach ($accounts as $account) {
            $isPolitics = ($account->ai_profile['primary_interest'] ?? null) === Interest::POLITICS;
            $this->assertSame($isPolitics, $account->interests()->where('interests.id', $politicsId)->exists());
            $this->assertNull($account->network_id);
        }
    }

    public function test_likes_reposts_and_follows_use_no_language_model(): void
    {
        $this->app->instance(TextGenerator::class, new class implements TextGenerator
        {
            public function generate(GenerationRequest $request): GenerationResult
            {
                throw new LogicException('The language model must not be called for engagement.');
            }
        });

        $human = $this->human();
        $post = Post::factory()->create(['user_id' => $human->id]);
        $persona = $this->persona();
        $actions = app(PersonaActions::class);

        $this->assertSame(AiAction::PUBLISHED, $actions->like($persona)->status);
        $this->assertSame(AiAction::PUBLISHED, $actions->repost($persona)->status);
        $this->assertSame(AiAction::PUBLISHED, $actions->follow($persona)->status);

        $this->assertSame(1, $post->fresh()->likes_count);
        $this->assertSame(1, $post->fresh()->reposts_count);
        // An AI follower is counted, but not as a person.
        $this->assertSame(1, $human->fresh()->followers_count);
        $this->assertSame(0, $human->fresh()->human_followers_count);

        // Nothing left to like, repost or follow.
        $this->assertSame('nothing_to_do', $actions->like($persona)->reason);
        $this->assertSame('nothing_to_do', $actions->repost($persona)->reason);
        $this->assertSame('nothing_to_do', $actions->follow($persona)->reason);
        $this->assertSame(0.0, app(CostGovernor::class)->spentToday());
    }

    // --- Planner and personas ---------------------------------------------

    public function test_the_planner_does_nothing_while_the_engine_is_off(): void
    {
        config(['ai.enabled' => false]);
        $this->persona();

        $summary = app(Planner::class)->tick(sync: true);

        $this->assertFalse($summary['enabled']);
        $this->assertDatabaseCount('ai_actions', 0);
    }

    public function test_the_planner_wakes_due_accounts_and_schedules_their_next_action(): void
    {
        $due = $this->persona(attributes: ['ai_profile' => ['actions_per_day' => 12, 'active_from' => 0, 'active_hours' => 24]]);
        $later = $this->persona();
        $paused = $this->persona();
        DB::table('users')->where('id', $due->id)->update(['ai_next_action_at' => now()->subMinute()]);
        DB::table('users')->where('id', $later->id)->update(['ai_next_action_at' => now()->addHour()]);
        DB::table('users')->where('id', $paused->id)->update(['ai_paused' => true]);

        $summary = app(Planner::class)->tick(sync: true);

        $this->assertSame(1, $summary['woken']);
        $this->assertSame(1, AiAction::query()->where('user_id', $due->id)->count());
        $this->assertSame(0, AiAction::query()->whereIn('user_id', [$later->id, $paused->id])->count());

        $next = Carbon::parse(DB::table('users')->where('id', $due->id)->value('ai_next_action_at'));
        $this->assertTrue($next->isFuture());
        $this->assertTrue($next->lessThan(now()->addHours(4)));
    }

    public function test_actions_are_scheduled_inside_active_hours(): void
    {
        // Awake 06:00-09:59 UTC, and it is now 09:55: the next action must
        // wait for tomorrow's window.
        $next = Planner::nextActionAt(
            ['actions_per_day' => 4, 'active_from' => 6, 'active_hours' => 4],
            Carbon::parse('2027-01-10 09:55:00', 'UTC'),
        );

        $this->assertSame('2027-01-11', $next->utc()->toDateString());
        $this->assertSame(6, (int) $next->utc()->format('G'));
    }

    public function test_bulk_personas_are_labelled_unique_and_cannot_sign_in(): void
    {
        $created = app(PersonaFactory::class)->create(120);

        $this->assertCount(120, $created);
        $this->assertSame(120, User::query()->where('is_ai', true)->count());
        $this->assertSame(120, User::query()->distinct()->count('username'));
        $this->assertSame(120, User::query()->distinct()->count('name'));
        $this->assertSame(0, User::query()->where('is_ai', true)->where(fn ($q) => $q->whereNotNull('email')->orWhereNotNull('password'))->count());
        $this->assertSame(0, User::query()->where('is_ai', true)->whereNull('ai_next_action_at')->count());

        $one = $created->first();
        $this->assertTrue($one->interests()->exists());
        $this->assertStringNotContainsString('AI account', $one->bio);
        $this->assertMatchesRegularExpression('/^[a-z0-9_]{3,20}$/', $one->username);

        $this->postJson('/api/v1/auth/login', ['login' => $one->username, 'password' => 'password'])->assertUnprocessable();
    }

    // --- Claude driver -----------------------------------------------------

    public function test_the_claude_driver_sends_a_valid_request_and_reads_usage(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'model' => 'claude-haiku-5-5',
            'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => '"Quiet session for gold. Patience over prediction."']],
            'usage' => ['input_tokens' => 120, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 800, 'output_tokens' => 40],
        ])]);

        $generator = new AnthropicGenerator('test-key', 'claude-haiku-5-5', 220, 5);
        $result = $generator->generate(new GenerationRequest($this->persona(), 'gold-commodities', $this->goldMove()));

        $this->assertSame('Quiet session for gold. Patience over prediction.', $result->text);
        $this->assertSame(120, $result->inputTokens);
        $this->assertSame(800, $result->cacheReadTokens);
        // 120 x $0.10 + 40 x $0.50 + 800 x $0.01, per million tokens.
        $this->assertEqualsWithDelta(0.00004, app(CostGovernor::class)->costOf($result), 0.0000001);

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request->hasHeader('x-api-key', 'test-key')
                && $request->hasHeader('anthropic-version', '2026-10-21')
                && $body['model'] === 'claude-haiku-5-5'
                && ! array_key_exists('temperature', $body)
                && $body['system'][0]['cache_control'] === ['type' => 'ephemeral']
                && ! str_contains($body['messages'][0]['content'], '1012');
        });
    }

    public function test_the_claude_driver_reports_refusals_errors_and_a_missing_key(): void
    {
        $request = new GenerationRequest($this->persona(), 'gold-commodities');

        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['stop_reason' => 'refusal', 'content' => []])
            ->push(['error' => ['message' => 'overloaded']], 529)
            ->push(['error' => ['message' => 'overloaded']], 529)]);

        foreach ([new AnthropicGenerator('test-key', 'claude-haiku-5-5'), new AnthropicGenerator('test-key', 'claude-haiku-5-5'), new AnthropicGenerator(null, 'claude-haiku-5-5')] as $generator) {
            try {
                $generator->generate($request);
                $this->fail('Expected GenerationFailed.');
            } catch (GenerationFailed) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // --- Live feed ---------------------------------------------------------

    public function test_the_feed_can_return_only_posts_newer_than_a_given_one(): void
    {
        $author = $this->human();
        $old = Post::factory()->create(['user_id' => $author->id]);
        $new = Post::factory()->create(['user_id' => $author->id]);
        Sanctum::actingAs($this->human());

        $this->getJson("/api/v1/feed?after_id={$old->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $new->id);

        $this->getJson("/api/v1/feed?after_id={$new->id}")->assertOk()->assertJsonCount(0, 'data');
    }

    // --- Engaging with members --------------------------------------------------

    public function test_a_members_post_is_reposted_and_liked_even_among_many_ai_posts(): void
    {
        $member = $this->human();
        $actions = app(PersonaActions::class);
        $publisher = app(PostPublisher::class);

        // Twenty AI posts for every one written by a person.
        foreach (range(1, 20) as $i) {
            $publisher->publish($this->persona(), "AI post number {$i} about the metals desk.");
        }
        $post = $publisher->publish($member, 'A member asking what everyone makes of gold this week.');

        $first = $this->persona();
        $this->assertSame($post->id, $actions->repost($first)->target_post_id);
        $this->assertSame($post->id, $actions->like($first)->target_post_id);

        // The post is noticed, not swamped: four AI reposts at most, then AI posts again.
        foreach (range(1, 8) as $i) {
            $actions->repost($this->persona());
        }
        $this->assertSame(4, Post::query()->where('repost_of_id', $post->id)->count());
    }

    public function test_a_member_who_never_chose_topics_is_not_ignored(): void
    {
        // An invited administrator, say: no topics, so no topic in common with anyone.
        $member = User::factory()->create(['birthdate' => '1990-01-01']);
        $post = app(PostPublisher::class)->publish($member, 'First post here, hello everyone.');
        $actions = app(PersonaActions::class);
        $persona = $this->persona();

        $this->assertSame($post->id, $actions->like($persona)->target_post_id);
        $this->assertSame($post->id, $actions->repost($persona)->target_post_id);
        $this->assertSame(AiAction::PUBLISHED, $actions->reply($persona)->status);
        $this->assertSame(AiAction::PUBLISHED, $actions->follow($persona)->status);
        $this->assertTrue(DB::table('follows')->where('follower_id', $persona->id)->where('followed_id', $member->id)->exists());
    }

    public function test_a_post_from_someone_in_distress_is_not_reposted(): void
    {
        $member = $this->human();
        app(PostPublisher::class)->publish($member, 'I lost everything and I want to end it all.');

        $this->assertSame('nothing_to_do', app(PersonaActions::class)->repost($this->persona())->reason);
    }
}
