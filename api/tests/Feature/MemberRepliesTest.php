<?php

namespace Tests\Feature;

use App\Ai\MemberReplies;
use App\Ai\PersonaActions;
use App\Ai\Persona\PersonaFactory;
use App\Ai\Text\GenerationRequest;
use App\Ai\Text\GenerationResult;
use App\Ai\Text\Prompts;
use App\Ai\Text\TextGenerator;
use App\Jobs\AnswerMember;
use App\Models\AiAction;
use App\Models\Network;
use App\Models\PlatformAdmin;
use App\Models\Post;
use App\Models\User;
use App\Networks\NetworkProvisioner;
use App\Social\PostPublisher;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * How profiles answer members' posts: which posts, how many replies, how
 * soon the first one comes, and what they are told about answering.
 */
class MemberRepliesTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    private Network $cera;

    private Network $xyz;

    private User $member;

    /** @var list<GenerationRequest> */
    public array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InterestSeeder::class);
        Storage::fake('public');
        Mail::fake();
        $this->owner = PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@socielbar.com', 'password' => 'a-long-dashboard-password']);

        $test = $this;
        $this->app->instance(TextGenerator::class, new class($test) implements TextGenerator
        {
            public function __construct(private MemberRepliesTest $test) {}

            public function generate(GenerationRequest $request): GenerationResult
            {
                $this->test->asked[] = $request;

                return new GenerationResult('Start small and learn how stops work first, number '.count($this->test->asked).'.', 'fake', 10, 10);
            }

            public function model(): string
            {
                return 'fake';
            }
        });

        $provisioner = app(NetworkProvisioner::class);
        $this->cera = $provisioner->create('CeraWealth')['network'];
        $this->xyz = $provisioner->create('XYZ Trading')['network'];
        $this->member = $this->person($this->cera);
    }

    private function person(Network $in, string $role = 'user'): User
    {
        return User::factory()->in($in)->create(['birthdate' => '1990-01-01', 'role' => $role]);
    }

    private function asOwner(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('X-Network', '')->withToken($this->owner->createToken('dashboard')->plainTextToken);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user)->withHeader('X-Network', Network::find($user->network_id)->slug);
    }

    private function profile(): User
    {
        $profile = app(PersonaFactory::class)->create(1)->first();
        $profile->forceFill(['ai_profile' => [...$profile->ai_profile, 'primary_interest' => 'forex', 'habits' => ['casing' => 'standard', 'length' => 'medium', 'emoji' => 'never', 'shorthand' => 'none', 'hashtags' => 'never', 'quirk' => 'none']]])->save();

        return $profile;
    }

    private function write(User $author, string $body): Post
    {
        return app(PostPublisher::class)->publish($author, $body, null, 'everyone');
    }

    private function setFor(Network $network, array $replies): void
    {
        $this->asOwner()->putJson("/api/admin/v1/networks/{$network->id}/writing", ['replies' => $replies])->assertOk();
    }

    public function test_the_owner_sets_replies_for_every_network_and_changes_them_for_one(): void
    {
        $this->asOwner()->getJson('/api/admin/v1/writing')->assertOk()
            ->assertJsonPath('data.replies', ['mode' => 'all', 'per_post' => 3, 'first_within' => 10]);

        $this->asOwner()->putJson('/api/admin/v1/writing', ['replies' => ['per_post' => 2], 'reply' => 'Answer the question first.'])->assertOk()
            ->assertJsonPath('data.replies', ['mode' => 'all', 'per_post' => 2, 'first_within' => 10])
            ->assertJsonPath('data.notes.reply', 'Answer the question first.');

        // A network changes one thing and follows the rest.
        $this->asOwner()->putJson("/api/admin/v1/networks/{$this->cera->id}/writing", ['replies' => ['mode' => 'questions', 'first_within' => 2]])->assertOk()
            ->assertJsonPath('data.replies', ['mode' => 'questions', 'first_within' => 2])
            ->assertJsonPath('data.replies_default.per_post', 2);
        $this->assertSame(['mode' => 'questions', 'per_post' => 2, 'first_within' => 2], MemberReplies::for($this->cera->id));
        $this->assertSame(['mode' => 'all', 'per_post' => 2, 'first_within' => 10], MemberReplies::for($this->xyz->id));

        // Saving notes leaves reply settings alone, and null goes back to the default.
        $this->asOwner()->putJson("/api/admin/v1/networks/{$this->cera->id}/writing", ['voice' => 'Plain.'])->assertOk()
            ->assertJsonPath('data.replies.mode', 'questions');
        $this->asOwner()->putJson("/api/admin/v1/networks/{$this->cera->id}/writing", ['replies' => ['mode' => null, 'first_within' => null]])->assertOk();
        $this->assertNull($this->cera->fresh()->ai_replies);

        foreach ([['per_post' => 6], ['per_post' => 0], ['first_within' => 7], ['mode' => 'sometimes']] as $bad) {
            $this->asOwner()->putJson('/api/admin/v1/writing', ['replies' => $bad])->assertStatus(422);
        }
        // Every network needs a value; only a single network can fall back.
        $this->asOwner()->putJson('/api/admin/v1/writing', ['replies' => ['mode' => null]])->assertStatus(422);
    }

    public function test_a_network_can_stop_profiles_answering_its_members(): void
    {
        $profile = $this->profile();
        $this->setFor($this->cera, ['mode' => 'off']);
        $this->write($this->member, 'Is gold a good hedge this year?');

        $this->assertSame('nothing_to_do', app(PersonaActions::class)->reply($profile)->reason);

        // Another network is unaffected.
        $elsewhere = $this->write($this->person($this->xyz), 'Is gold a good hedge this year?');
        $answered = app(PersonaActions::class)->reply($profile);
        $this->assertSame(AiAction::PUBLISHED, $answered->status);
        $this->assertSame($elsewhere->id, $answered->target_post_id);
    }

    public function test_questions_only_means_posts_without_a_question_are_left_alone(): void
    {
        $profile = $this->profile();
        $this->setFor($this->cera, ['mode' => 'questions']);
        $this->write($this->member, 'Gold looks stretched to me.');

        $this->assertSame('nothing_to_do', app(PersonaActions::class)->reply($profile)->reason);

        $question = $this->write($this->member, 'Does gold look stretched to anyone else?');
        $this->assertSame($question->id, app(PersonaActions::class)->reply($profile)->target_post_id);
    }

    public function test_a_members_post_gets_no_more_replies_than_the_network_allows(): void
    {
        $this->setFor($this->cera, ['per_post' => 1]);
        $post = $this->write($this->member, 'Is gold a good hedge this year?');

        $this->assertSame(AiAction::PUBLISHED, app(PersonaActions::class)->reply($this->profile(), $post)->status);
        $this->assertSame('nothing_to_do', app(PersonaActions::class)->reply($this->profile(), $post)->reason);

        $this->setFor($this->cera, ['per_post' => 2]);
        $this->assertSame(AiAction::PUBLISHED, app(PersonaActions::class)->reply($this->profile(), $post)->status);
        $this->assertSame(2, Post::query()->where('reply_to_id', $post->id)->count());
    }

    public function test_posting_queues_the_first_reply_inside_the_networks_time(): void
    {
        Queue::fake();
        $this->setFor($this->cera, ['first_within' => 2]);

        $post = $this->as($this->member)->postJson('/api/v1/posts', ['body' => 'Is gold a good hedge this year?'])->assertCreated()->json('data.id');

        Queue::assertPushed(AnswerMember::class, function (AnswerMember $job) use ($post) {
            $seconds = now()->diffInSeconds($job->delay, true);

            return $job->postId === $post && $seconds >= 19 && $seconds <= 121;
        });

        // Not for posts the team should answer, nor where answering is off, nor for staff.
        Queue::fake();
        $this->as($this->member)->postJson('/api/v1/posts', ['body' => 'is cerawealth legit?'])->assertCreated();
        $this->as($this->person($this->cera, 'operator'))->postJson('/api/v1/posts', ['body' => 'Any questions about the new app?'])->assertCreated();
        $this->setFor($this->cera, ['mode' => 'off']);
        $this->as($this->member)->postJson('/api/v1/posts', ['body' => 'Is gold a good hedge this year?'])->assertCreated();
        Queue::assertNotPushed(AnswerMember::class);
    }

    public function test_the_queued_job_answers_the_post_once(): void
    {
        $this->profile();
        $this->profile();
        $post = $this->write($this->member, 'Is gold a good hedge this year?');

        (new AnswerMember($post->id))->handle(app(PersonaActions::class), app(\App\Ai\Cost\CostGovernor::class));
        (new AnswerMember($post->id))->handle(app(PersonaActions::class), app(\App\Ai\Cost\CostGovernor::class));

        $replies = Post::query()->where('reply_to_id', $post->id)->get();
        $this->assertCount(1, $replies);
        $this->assertTrue((bool) $replies[0]->is_ai);

        // Turned off after it was queued: nothing.
        $later = $this->write($this->member, 'And silver?');
        $this->setFor($this->cera, ['mode' => 'off']);
        (new AnswerMember($later->id))->handle(app(PersonaActions::class), app(\App\Ai\Cost\CostGovernor::class));
        $this->assertSame(0, Post::query()->where('reply_to_id', $later->id)->count());
    }

    public function test_reply_notes_are_given_only_when_answering_a_member(): void
    {
        $this->asOwner()->putJson('/api/admin/v1/writing', ['reply' => 'COMMON-REPLY'])->assertOk();
        $this->asOwner()->putJson("/api/admin/v1/networks/{$this->cera->id}/writing", ['reply' => 'CERA-REPLY'])->assertOk();

        $profile = $this->profile();
        $memberPost = $this->write($this->member, 'Is gold a good hedge this year?');
        $profilePost = $this->write($this->profile(), 'Gold looks stretched.');

        $toMember = Prompts::user(new GenerationRequest($profile, 'forex', replyTo: $memberPost, move: 'answer'));
        $this->assertStringContainsString('How to answer members: COMMON-REPLY', $toMember);
        $this->assertStringContainsString('How to answer members: CERA-REPLY', $toMember);

        $this->assertStringNotContainsString('REPLY', Prompts::user(new GenerationRequest($profile, 'forex', replyTo: $profilePost, move: 'add')));
        $this->assertStringNotContainsString('REPLY', Prompts::user(new GenerationRequest($profile, 'forex', kind: 'opinion')));

        // The dashboard preview shows the reply request, with the note as typed.
        $preview = $this->asOwner()->postJson('/api/admin/v1/writing/preview', ['network_id' => $this->cera->id, 'reply' => 'TYPED-REPLY'])->assertOk()->json('data.instructions');
        $this->assertStringContainsString('How to answer members: TYPED-REPLY', $preview);
        $this->assertStringContainsString('How to answer members: COMMON-REPLY', $preview);
    }
}
