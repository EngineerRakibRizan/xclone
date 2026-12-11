<?php

namespace Tests\Feature;

use App\Ai\Persona\Behaviour;
use App\Ai\Persona\Habits;
use App\Ai\Persona\PersonaFactory;
use App\Ai\Safety\StyleCheck;
use App\Ai\PersonaActions;
use App\Ai\Text\GenerationRequest;
use App\Ai\Text\GenerationResult;
use App\Ai\Text\Prompts;
use App\Ai\Text\TemplateGenerator;
use App\Ai\Text\TextGenerator;
use App\Models\AiAction;
use App\Models\Interest;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Profiles that behave differently from one another, and talk to each other. */
class LivelyFeedTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<GenerationRequest> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InterestSeeder::class);

        // Writes a different line every time and remembers what it was asked for.
        $this->app->instance(TextGenerator::class, new class($this->asked) implements TextGenerator
        {
            public function __construct(private array &$asked) {}

            public function generate(GenerationRequest $request): GenerationResult
            {
                $this->asked[] = $request;
                $words = ['amber', 'birch', 'cedar', 'delta', 'ember', 'fjord', 'grove', 'harbour', 'island', 'juniper', 'kestrel', 'lagoon', 'meadow', 'north', 'orchard', 'prairie'];
                // Eight words chosen by a hash of the count: no two lines are alike.
                $line = ucfirst(implode(' ', array_map(fn (string $hex) => $words[hexdec($hex)], str_split(substr(md5((string) count($this->asked)), 0, 8)))));

                return new GenerationResult($request->kind === 'question' || $request->move === 'followup' ? $line.'?' : $line.'.');
            }
        });
    }

    private function persona(array $profile = [], string $interest = 'gold-commodities'): User
    {
        $persona = User::factory()->ai()->create(['ai_profile' => $profile + ['primary_interest' => $interest]]);
        $persona->interests()->attach(Interest::query()->where('slug', $interest)->value('id'));

        return $persona;
    }

    public function test_new_profiles_are_given_different_roles_outlooks_and_rhythms(): void
    {
        $profiles = app(PersonaFactory::class)->create(300)->map(fn (User $u) => $u->ai_profile);

        $this->assertEqualsCanonicalizing(['voice', 'asker', 'replier', 'curator', 'reader'], $profiles->pluck('role')->unique()->values()->all());
        $this->assertGreaterThanOrEqual(4, $profiles->pluck('outlook')->unique()->count());
        // Not everyone keeps the same hours or posts at the same rate.
        $this->assertGreaterThanOrEqual(6, $profiles->pluck('active_hours')->unique()->count());
        $this->assertGreaterThanOrEqual(10, $profiles->pluck('actions_per_day')->unique()->count());
    }

    public function test_profiles_made_before_roles_existed_still_get_one_and_keep_it(): void
    {
        $roles = [];
        foreach (range(1, 60) as $i) {
            $old = $this->persona();
            $this->assertSame(Behaviour::roleOf($old), Behaviour::roleOf($old->fresh()));
            $roles[] = Behaviour::roleOf($old);
        }

        $this->assertGreaterThanOrEqual(4, count(array_unique($roles)));
    }

    public function test_a_role_decides_what_a_profile_mostly_does(): void
    {
        $count = function (string $role): array {
            $persona = $this->persona(['role' => $role]);
            $tally = array_fill_keys(PersonaActions::TYPES, 0);
            foreach (range(1, 400) as $i) {
                $tally[Behaviour::weighted(Behaviour::actionWeights($persona))]++;
            }

            return $tally;
        };

        $voice = $count('voice');
        $replier = $count('replier');
        $reader = $count('reader');

        $this->assertGreaterThan($voice['reply'], $voice['post']);
        $this->assertGreaterThan($replier['post'] * 3, $replier['reply']);
        $this->assertGreaterThan($reader['post'] + $reader['reply'], $reader['like']);
    }

    public function test_an_asker_mostly_asks_and_a_voice_mostly_states(): void
    {
        $kinds = function (string $role): array {
            $persona = $this->persona(['role' => $role]);
            foreach (range(1, 40) as $i) {
                app(PersonaActions::class)->post($persona);
            }
            $kinds = array_count_values(array_map(fn (GenerationRequest $r) => (string) $r->kind, $this->asked));
            $this->asked = [];

            return $kinds + ['opinion' => 0, 'question' => 0, 'discussion' => 0];
        };

        $asker = $kinds('asker');
        $voice = $kinds('voice');

        $this->assertGreaterThan($asker['opinion'], $asker['question']);
        $this->assertGreaterThan($voice['question'], $voice['opinion']);
        // Questions really are published as questions.
        $this->assertGreaterThan(10, Post::query()->where('body', 'like', '%?')->count());
    }

    public function test_the_writer_is_told_what_kind_of_post_or_reply_is_wanted(): void
    {
        $persona = $this->persona(['outlook' => 'contrarian']);
        $post = Post::factory()->create(['user_id' => $this->persona()->id, 'body' => 'Patience beats speed in metals.']);

        $question = Prompts::user(new GenerationRequest($persona, 'gold-commodities', kind: 'question'));
        $this->assertStringContainsString('open question', $question);
        $this->assertStringContainsString('Distrusts consensus', $question);

        $this->assertStringContainsString('Start a discussion', Prompts::user(new GenerationRequest($persona, 'gold-commodities', kind: 'discussion')));

        $pushback = Prompts::user(new GenerationRequest($persona, 'gold-commodities', replyTo: $post, move: 'pushback'));
        $this->assertStringContainsString('as one more angle and not a correction', $pushback);
        $this->assertStringContainsString('Patience beats speed in metals.', $pushback);
    }

    public function test_the_built_in_writer_asks_real_questions_and_answers_in_kind(): void
    {
        $writer = new TemplateGenerator;
        $persona = $this->persona();

        $question = $writer->generate(new GenerationRequest($persona, 'forex', kind: 'question'))->text;
        $this->assertMatchesRegularExpression('/\?( #\w+)?$/', $question);

        $post = Post::factory()->create(['user_id' => $this->persona()->id, 'body' => 'Which session do you find easiest to read?']);
        $followup = $writer->generate(new GenerationRequest($persona, 'forex', replyTo: $post, move: 'followup'))->text;
        $this->assertStringEndsWith('?', $followup);
    }

    public function test_a_question_is_answered_and_the_asker_answers_back(): void
    {
        $asker = $this->persona(['role' => 'asker']);
        $question = Post::factory()->create(['user_id' => $asker->id, 'is_ai' => true, 'body' => 'What do you watch first when metals move?']);
        $actions = app(PersonaActions::class);

        $friend = $this->persona(['role' => 'replier']);
        $answer = $actions->reply($friend);
        $this->assertSame(AiAction::PUBLISHED, $answer->status);
        $this->assertSame('answer', end($this->asked)->move);
        $this->assertSame($question->id, Post::find($answer->post_id)->reply_to_id);

        // The asker now has two places to reply: nowhere else but under the answer.
        $back = $actions->reply($asker);
        $this->assertSame(AiAction::PUBLISHED, $back->status);
        $this->assertSame($answer->post_id, Post::find($back->post_id)->reply_to_id);
        // Deep in a thread, the writer is still shown how it started.
        $this->assertSame($question->id, end($this->asked)->thread?->id);
        $this->assertStringContainsString('What do you watch first when metals move?', Prompts::user(end($this->asked)));
    }

    public function test_a_thread_grows_but_nobody_holds_forth_and_it_ends(): void
    {
        config(['ai.planner.max_ai_replies_per_ai_post' => 6, 'ai.planner.max_own_posts_per_thread' => 3, 'ai.planner.max_reply_depth' => 4]);
        $question = Post::factory()->create(['user_id' => $this->persona()->id, 'is_ai' => true, 'body' => 'Is gold still where people hide?']);
        $actions = app(PersonaActions::class);
        $crowd = collect(range(1, 8))->map(fn () => $this->persona());

        // Everyone keeps trying to reply for a long time.
        foreach (range(1, 12) as $round) {
            foreach ($crowd as $persona) {
                $actions->reply($persona);
            }
        }

        $thread = Post::query()->where('root_id', $question->id)->get();
        $this->assertGreaterThanOrEqual(8, $thread->count(), 'A question should grow into a real thread.');
        $this->assertLessThanOrEqual(6, $thread->where('reply_to_id', $question->id)->count());
        $this->assertLessThanOrEqual(4, $thread->max('depth'));
        // No account wrote more than three times in it.
        $this->assertLessThanOrEqual(3, $thread->countBy('user_id')->max());
        // And it has stopped: nobody has anything left to add.
        foreach ($crowd as $persona) {
            $this->assertSame('nothing_to_do', $actions->reply($persona)->reason);
        }
    }

    public function test_a_persons_post_is_still_noticed_but_not_swamped(): void
    {
        config(['ai.planner.max_reply_depth' => 1]);
        $person = User::factory()->create(['birthdate' => '1990-01-01']);
        $person->interests()->attach(Interest::query()->where('slug', 'gold-commodities')->value('id'));
        $post = Post::factory()->create(['user_id' => $person->id, 'body' => 'First week following gold properly.']);
        $actions = app(PersonaActions::class);

        foreach (range(1, 8) as $i) {
            $actions->reply($this->persona());
        }

        $this->assertSame((int) config('ai.planner.max_ai_replies_per_post'), Post::query()->where('reply_to_id', $post->id)->count());
    }

    // --- Writing habits ------------------------------------------------------------

    public function test_profiles_type_differently_from_one_another_and_the_same_way_every_time(): void
    {
        $profiles = app(PersonaFactory::class)->create(200);
        $habits = $profiles->map(fn (User $u) => Habits::of($u));

        // Every habit shows several of its choices across the crowd.
        foreach (['casing', 'length', 'emoji', 'shorthand', 'hashtags', 'quirk'] as $habit) {
            $this->assertGreaterThanOrEqual(3, $habits->pluck($habit)->unique()->count(), $habit);
        }
        // Few profiles type exactly alike.
        $this->assertGreaterThan(80, $habits->map(fn ($h) => implode('|', $h))->unique()->count());
        // Most people use capitals, and most never use emoji or hashtags.
        $this->assertGreaterThan(80, $habits->where('casing', 'standard')->count());
        $this->assertGreaterThan(80, $habits->where('emoji', 'never')->count());

        // A profile keeps its habits, and one made before habits existed gets a stable set.
        $one = $profiles->first();
        $this->assertSame(Habits::of($one), Habits::of($one->fresh()));
        $old = $this->persona();
        $this->assertSame(Habits::of($old), Habits::of($old->fresh()));
    }

    public function test_the_writer_is_given_the_profiles_habits(): void
    {
        $quiet = $this->persona(['habits' => ['casing' => 'lowercase', 'length' => 'terse', 'emoji' => 'never', 'shorthand' => 'some', 'hashtags' => 'never', 'quirk' => 'ellipsis']]);
        $loud = $this->persona(['habits' => ['casing' => 'standard', 'length' => 'long', 'emoji' => 'often', 'shorthand' => 'none', 'hashtags' => 'often', 'quirk' => 'emphasis']]);

        $prompt = Prompts::user(new GenerationRequest($quiet, 'forex', kind: 'opinion'));
        $this->assertStringContainsString('Writing habits:', $prompt);
        $this->assertStringContainsString('lower case', $prompt);
        $this->assertStringContainsString('Never uses emoji', $prompt);
        $this->assertStringContainsString('three dots', $prompt);
        $this->assertStringContainsString('Form: ', $prompt);
        $this->assertStringContainsString('Follow the account\'s writing habits exactly', Prompts::system());

        // An account that never uses hashtags is never asked for one; one that often does, usually is.
        $asked = fn (User $u) => collect(range(1, 60))->filter(fn () => str_contains(Prompts::user(new GenerationRequest($u, 'forex', kind: 'opinion')), 'End with one relevant hashtag'))->count();
        $this->assertSame(0, $asked($quiet));
        $this->assertGreaterThan(25, $asked($loud));
        $this->assertStringContainsString('ONE word in capitals', Prompts::user(new GenerationRequest($loud, 'forex', kind: 'opinion')));
    }

    public function test_the_built_in_writer_keeps_to_a_lower_case_profiles_casing(): void
    {
        $lower = $this->persona(['habits' => ['casing' => 'lowercase']]);
        $writer = new TemplateGenerator;

        foreach (range(1, 15) as $i) {
            $text = $writer->generate(new GenerationRequest($lower, 'stocks', kind: 'opinion'))->text;
            $body = trim(preg_replace('/#\w+/', '', $text));

            $this->assertSame(mb_strtolower($body), $body);
            $this->assertStringEndsNotWith('.', $body);
        }

        $this->assertSame('Agreed. It holds.', Habits::apply('Agreed. It holds.', $this->persona(['habits' => ['casing' => 'standard']])));
        $this->assertSame('agreed. it holds #Forex', Habits::apply('Agreed. It holds. #Forex', $lower));
    }

    // --- Reading as written by a person --------------------------------------------

    public function test_drafts_that_read_as_machine_written_are_recognised(): void
    {
        $plain = $this->persona(['habits' => ['emoji' => 'never']]);
        $emoji = $this->persona(['habits' => ['emoji' => 'often']]);

        foreach ([
            'Every new pattern we process brings a clearer view of how decentralised systems evolve. Excited to keep learning alongside all of you today!',
            'There is always something wonderful about the way a simple match can bring so many people together. #Football #TheBeautifulGame',
            'Parameter scaling: expanded capacity enables broader context retention. Inference latency: overhead increases proportionally.',
            "In today's fast-paced markets, it's important to stay informed.",
            'Great win! What a night! Football at its best.',
            'Patience pays off — every single time.',
            'Midfield control decides it #Football #Tactics',
            'One for the purists #TheBeautifulGame',
            'Here is what matters most about set pieces.',
            'Solid shift from the back line today 🔥',
        ] as $draft) {
            $this->assertNotNull(StyleCheck::tell($draft, $plain), "Should be caught: {$draft}");
        }

        foreach ([
            'honestly the hardest part of any plan is doing nothing when nothing needs doing',
            'Set pieces. Every season people act surprised and every season it is set pieces.',
            'not sure I buy it tbh. sounds right until you ask who benefits',
            'Depends. On a calm week, sure. On a week like this one - no chance.',
            'who else checks the same chart every ten minutes and learns nothing #forex',
            'Good defending is boring to watch and that is fine!',
        ] as $post) {
            $this->assertNull(StyleCheck::tell($post, $plain), "Should pass: {$post}");
        }

        // An account that does use emoji may use one.
        $this->assertNull(StyleCheck::tell('Solid shift from the back line today 🔥', $emoji));
        // The writer is shown what good and bad look like.
        $this->assertStringContainsString('How posts here sound', Prompts::system());
        $this->assertStringContainsString('Never like these', Prompts::system());
    }

    public function test_a_machine_sounding_draft_is_written_once_more_and_only_a_good_one_is_posted(): void
    {
        $drafts = [];
        $writer = function (array $answers) use (&$drafts) {
            $drafts = [];
            $this->app->instance(TextGenerator::class, new class($answers, $drafts) implements TextGenerator
            {
                public function __construct(private array $answers, private array &$asked) {}

                public function generate(GenerationRequest $request): GenerationResult
                {
                    $this->asked[] = $request;

                    return new GenerationResult($this->answers[count($this->asked) - 1], inputTokens: 100, outputTokens: 20);
                }
            });
        };
        $persona = $this->persona(['role' => 'voice', 'habits' => ['emoji' => 'never']]);

        // First draft is cheerful marketing; the second is fine and is what gets posted.
        $writer(["In today's fast-paced markets, it's important to stay informed!", 'half of this is patience and the other half is also patience']);
        $action = app(PersonaActions::class)->post($persona);

        $this->assertSame(AiAction::PUBLISHED, $action->status);
        $this->assertSame('half of this is patience and the other half is also patience', Post::find($action->post_id)->body);
        $this->assertCount(2, $drafts);
        $this->assertNull($drafts[0]->redo);
        $this->assertStringContainsString('fast-paced', $drafts[1]->redo);
        $this->assertStringContainsString('thrown away', Prompts::user($drafts[1]));
        // Both drafts were paid for, and the record says so.
        $this->assertSame(200, $action->input_tokens);

        // Two bad drafts in a row: nothing is posted.
        $writer(['Excited to share this with all of you!', 'What a fascinating time to be watching the markets.']);
        $posts = Post::count();
        $blocked = app(PersonaActions::class)->post($persona);

        $this->assertSame(AiAction::BLOCKED, $blocked->status);
        $this->assertSame('sounds_written', $blocked->reason);
        $this->assertSame($posts, Post::count());
    }
}
