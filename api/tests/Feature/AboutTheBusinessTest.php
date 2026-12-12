<?php

namespace Tests\Feature;

use App\Ai\PersonaActions;
use App\Ai\Persona\PersonaFactory;
use App\Ai\Text\GenerationRequest;
use App\Ai\Text\GenerationResult;
use App\Ai\Text\Prompts;
use App\Ai\Text\TextGenerator;
use App\Models\AiAction;
use App\Models\Network;
use App\Models\Post;
use App\Models\User;
use App\Networks\AboutTheBusiness;
use App\Networks\NetworkProvisioner;
use App\Networks\OfficialAccount;
use App\Social\PostPublisher;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Questions about the business itself: automated profiles stay out of them
 * and they wait, in front of the team, for the business to answer as itself.
 */
class AboutTheBusinessTest extends TestCase
{
    use RefreshDatabase;

    private Network $cera;

    private Network $xyz;

    private User $member;

    private User $admin;

    /** What the stand-in writer says next. */
    public string $line = 'Patience beats speed more often than people admit.';

    /** @var list<GenerationRequest> */
    public array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InterestSeeder::class);
        Storage::fake('public');
        Mail::fake();

        $test = $this;
        $this->app->instance(TextGenerator::class, new class($test) implements TextGenerator
        {
            public function __construct(private AboutTheBusinessTest $test) {}

            public function generate(GenerationRequest $request): GenerationResult
            {
                $this->test->asked[] = $request;

                return new GenerationResult($this->test->line.' '.count($this->test->asked), 'fake', 10, 10);
            }

            public function model(): string
            {
                return 'fake';
            }
        });

        $provisioner = app(NetworkProvisioner::class);
        $this->cera = $provisioner->create('CeraWealth')['network'];
        $this->xyz = $provisioner->create('XYZ Trading')['network'];
        $this->member = User::factory()->in($this->cera)->create(['birthdate' => '1990-01-01']);
        $this->admin = User::factory()->in($this->cera)->create(['birthdate' => '1990-01-01', 'role' => 'network_admin']);
    }

    private function write(User $author, string $body, ?Post $parent = null): Post
    {
        return app(PostPublisher::class)->publish($author, $body, $parent, 'everyone');
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user)->withHeader('X-Network', Network::find($user->network_id)->slug);
    }

    /** A profile with nothing else to reply to, so its only choice is the member's post. */
    private function profile(?Network $in = null): User
    {
        $profile = app(PersonaFactory::class)->create(1, [], $in)->first();
        $profile->forceFill(['ai_profile' => [...$profile->ai_profile, 'primary_interest' => 'forex', 'habits' => ['casing' => 'standard', 'length' => 'medium', 'emoji' => 'never', 'shorthand' => 'none', 'hashtags' => 'never', 'quirk' => 'none']]])->save();

        return $profile;
    }

    public function test_it_recognises_the_business_by_name_however_a_member_types_it(): void
    {
        foreach (['is cerawealth legit ?', 'Has anyone used Cera Wealth?', 'CERA-WEALTH support is slow', 'thinking about cerawealth.'] as $text) {
            $this->assertTrue(AboutTheBusiness::namesIt($text, $this->cera->id), $text);
        }

        $this->assertFalse(AboutTheBusiness::namesIt('Wealth is built slowly.', $this->cera->id));
        $this->assertFalse(AboutTheBusiness::namesIt('Has anyone used XYZ Trading?', $this->cera->id));
        // A profile shared by every network keeps clear of all their names.
        $this->assertTrue(AboutTheBusiness::namesIt('Has anyone used xyz trading?', null));

        // Trust, withdrawals and refunds are the team's to answer even with no name in them.
        foreach (['is this site legit?', 'How long do withdrawals take', 'can I get a refund', 'Is the broker regulated?'] as $text) {
            $this->assertTrue(AboutTheBusiness::isForTheTeam($text, $this->cera->id), $text);
        }
        $this->assertFalse(AboutTheBusiness::isForTheTeam('Is gold a good hedge this year?', $this->cera->id));

        // A network called something ordinary does not silence that word.
        app(NetworkProvisioner::class)->create('Gold');
        $this->assertFalse(AboutTheBusiness::namesIt('Gold looks stretched to me.', null));
    }

    public function test_no_automated_profile_answers_a_question_about_the_business(): void
    {
        $actions = app(PersonaActions::class);
        $shared = $this->profile();
        $own = $this->profile($this->cera);

        $question = $this->write($this->member, 'is cerawealth legit ?');
        $unnamed = $this->write($this->member, 'How long do withdrawals take here?');
        // The business answers; a profile does not pile in under the thread either.
        $official = $this->write(OfficialAccount::for($this->cera), 'We are registered and withdrawals are processed within two working days.', $question);

        foreach ([$shared, $own] as $profile) {
            $this->assertSame('nothing_to_do', $actions->reply($profile)->reason);
        }
        $this->assertSame(0, Post::query()->where('is_ai', true)->count());

        // An ordinary question from the same member is answered as before, warmly.
        $ordinary = $this->write($this->member, 'Is gold a good hedge this year?');
        $done = $actions->reply($shared);
        $this->assertSame(AiAction::PUBLISHED, $done->status);
        $this->assertSame($ordinary->id, $done->target_post_id);
        $this->assertStringContainsString('member of the community', Prompts::user(end($this->asked)));

        $this->assertNotNull($official->id);
        $this->assertNotNull($unnamed->id);
    }

    public function test_a_profile_never_gets_to_post_a_line_that_names_the_business(): void
    {
        $actions = app(PersonaActions::class);
        $shared = $this->profile();
        $this->write($this->member, 'Is gold a good hedge this year?');

        // Praise or doubt, it makes no difference: the draft is thrown away.
        foreach (['CeraWealth has been great for a long while now.', 'I would stay away from xyz trading honestly.'] as $line) {
            $this->line = $line;
            $blocked = $actions->reply($shared);
            $this->assertSame(AiAction::BLOCKED, $blocked->status, $line);
            $this->assertSame('names_the_business', $blocked->reason);
        }

        $this->line = 'Patience beats speed more often than people admit.';
        $this->assertSame(AiAction::PUBLISHED, $actions->post($shared)->status);

        $this->assertStringContainsString('you have never been its customer', Prompts::system());
    }

    public function test_a_member_is_never_argued_with(): void
    {
        $actions = app(PersonaActions::class);
        $this->write($this->member, 'Rates are staying higher for longer and that is fine by me.');

        // Contrarian profiles, which push back half the time with other profiles.
        // Each one is removed after its turn so the next can answer the member too.
        foreach (range(1, 12) as $n) {
            $profile = $this->profile();
            $profile->forceFill(['ai_profile' => [...$profile->ai_profile, 'outlook' => 'contrarian']])->save();
            $actions->reply($profile);
            Post::query()->where('user_id', $profile->id)->forceDelete();
        }

        $toMembers = array_filter($this->asked, fn (GenerationRequest $request) => ! $request->replyTo->is_ai);
        $this->assertCount(12, $toMembers);
        $moves = array_unique(array_map(fn (GenerationRequest $request) => $request->move, $toMembers));
        $this->assertNotEmpty($moves);
        $this->assertNotContains('pushback', $moves);
    }

    public function test_the_question_waits_in_front_of_the_team_until_the_business_answers(): void
    {
        $question = $this->write($this->member, 'is cerawealth legit ?');
        $this->write($this->member, 'Gold looks stretched to me.');
        // Another business's members are no concern of this team's.
        $this->write(User::factory()->in($this->xyz)->create(['birthdate' => '1990-01-01']), 'is xyz trading legit?');

        $this->as($this->admin)->postJson('/api/v1/manage/activity/seen')->assertOk();
        $this->travel(1)->minutes();

        // Looked at, but not answered: it still counts and still leads the list.
        $this->as($this->admin)->getJson('/api/v1/manage/badges')->assertOk()->assertJsonPath('data.activity', 1);
        $activity = $this->as($this->admin)->getJson('/api/v1/manage/activity')->assertOk();
        $activity->assertJsonPath('data.counts.questions', 1)
            ->assertJsonPath('data.items.0.post_id', $question->id)
            ->assertJsonPath('data.items.0.for_team', true)
            ->assertJsonPath('data.items.0.is_new', true)
            ->assertJsonPath('data.items.1.for_team', false);

        // The team answers as the business, with its official mark.
        $this->as($this->admin)->postJson('/api/v1/manage/posts', ['body' => 'We are registered and regulated. Details are on our About page.', 'reply_to_id' => $question->id])->assertCreated();

        $answer = Post::query()->where('reply_to_id', $question->id)->firstOrFail();
        $this->assertTrue((bool) $answer->user->is_official);
        $this->as($this->admin)->getJson('/api/v1/manage/badges')->assertOk()->assertJsonPath('data.activity', 0);
        $this->as($this->admin)->getJson('/api/v1/manage/activity')->assertOk()
            ->assertJsonPath('data.counts.questions', 0)->assertJsonMissing(['for_team' => true]);
    }
}
