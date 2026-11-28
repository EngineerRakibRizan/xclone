<?php

namespace Tests\Feature;

use App\Ai\PersonaActions;
use App\Models\AiAction;
use App\Models\Interest;
use App\Models\Network;
use App\Models\Post;
use App\Models\User;
use App\Social\Engagement;
use App\Social\PostPublisher;
use App\Tenancy\CurrentNetwork;
use Database\Seeders\InterestSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two businesses on the same platform must never see each other's people,
 * posts, interactions or sign-ins. Shared AI accounts appear in both.
 */
class NetworkIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Network $acme;

    private Network $globex;

    private User $alice;   // a person in Acme

    private User $bob;     // a person in Globex

    private User $ai;      // shared AI account

    protected function setUp(): void
    {
        parent::setUp();

        $this->acme = Network::factory()->create(['name' => 'Acme Trading', 'slug' => 'acme']);
        $this->globex = Network::factory()->create(['name' => 'Globex Capital', 'slug' => 'globex']);

        $this->alice = User::factory()->in($this->acme)->create(['username' => 'alice', 'email' => 'alice@example.com']);
        $this->bob = User::factory()->in($this->globex)->create(['username' => 'bob', 'email' => 'bob@example.com']);
        $this->ai = User::factory()->ai()->create(['username' => 'aurum_desk']);
    }

    /** Sign in for real, so the token check is part of what is tested. */
    private function as(User $user, Network $network): static
    {
        $this->app['auth']->forgetGuards();

        return $this->onNetwork($network)->withToken($user->createToken('test')->plainTextToken);
    }

    // --- Which network a request is for -------------------------------------

    public function test_a_request_must_name_a_network_that_exists_and_is_active(): void
    {
        $this->withHeader('X-Network', '')->getJson('/api/v1/network')->assertNotFound();
        $this->withHeader('X-Network', 'nosuchplace')->getJson('/api/v1/network')
            ->assertNotFound()->assertJsonPath('code', 'network_not_found');
        $this->withHeader('X-Network', "acme' or 1=1")->getJson('/api/v1/network')->assertNotFound();

        $this->acme->forceFill(['status' => Network::SUSPENDED])->save();
        $this->onNetwork($this->acme)->getJson('/api/v1/network')
            ->assertForbidden()->assertJsonPath('code', 'network_suspended');

        // Suspending one network leaves the others running.
        $this->onNetwork($this->globex)->getJson('/api/v1/network')->assertOk();
    }

    public function test_a_network_describes_itself_and_counts_people_and_ai_accounts_separately(): void
    {
        User::factory()->in($this->acme)->count(2)->create();

        $this->onNetwork($this->acme)->getJson('/api/v1/network')
            ->assertOk()
            ->assertJsonPath('data.name', 'Acme Trading')
            ->assertJsonPath('data.slug', 'acme')
            ->assertJsonPath('data.people_count', 3)       // alice + 2, never bob
            ->assertJsonPath('data.ai_accounts_count', 1);
    }

    // --- Accounts and sign-in -------------------------------------------------

    public function test_registration_joins_the_network_the_request_is_for_and_nothing_else(): void
    {
        $response = $this->onNetwork($this->acme)->postJson('/api/v1/auth/register', [
            'name' => 'Nadia Karim',
            'username' => 'nadia_k',
            'email' => 'nadia@example.com',
            'password' => 'correct-horse-9',
            'birthdate' => '1998-03-02',
            'network_id' => $this->globex->id, // ignored
            'role' => 'network_admin',         // ignored
        ])->assertCreated();

        $user = User::query()->where('username', 'nadia_k')->sole();
        $this->assertSame($this->acme->id, $user->network_id);
        $this->assertSame('user', $user->role);
        $this->assertFalse($user->is_ai);
    }

    public function test_the_same_email_and_username_can_exist_on_two_networks(): void
    {
        $details = [
            'name' => 'Alice Again',
            'username' => 'alice',
            'email' => 'alice@example.com',
            'password' => 'correct-horse-9',
            'birthdate' => '1998-03-02',
        ];

        // Taken in Acme...
        $this->onNetwork($this->acme)->postJson('/api/v1/auth/register', $details)
            ->assertUnprocessable()->assertJsonValidationErrors(['username', 'email']);

        // ...free in Globex, and Globex learns nothing about Acme's members.
        $this->onNetwork($this->globex)->postJson('/api/v1/auth/register', $details)->assertCreated();

        $this->assertSame(2, User::query()->where('email', 'alice@example.com')->count());
    }

    public function test_nobody_can_register_a_shared_ai_accounts_username(): void
    {
        $this->onNetwork($this->globex)->postJson('/api/v1/auth/register', [
            'name' => 'Impostor',
            'username' => 'Aurum_Desk',
            'email' => 'impostor@example.com',
            'password' => 'correct-horse-9',
            'birthdate' => '1998-03-02',
        ])->assertUnprocessable()->assertJsonValidationErrors('username');

        // The database refuses it too, whichever side arrives second.
        $this->expectException(QueryException::class);
        DB::transaction(fn () => User::factory()->in($this->acme)->create(['username' => 'AURUM_desk']));
    }

    public function test_an_account_only_signs_in_on_its_own_network(): void
    {
        $this->alice->forceFill(['password' => 'correct-horse-9'])->save();

        $this->onNetwork($this->globex)->postJson('/api/v1/auth/login', ['login' => 'alice@example.com', 'password' => 'correct-horse-9'])
            ->assertUnprocessable();

        $this->onNetwork($this->acme)->postJson('/api/v1/auth/login', ['login' => 'alice@example.com', 'password' => 'correct-horse-9'])
            ->assertOk();
    }

    public function test_a_sign_in_token_is_refused_on_every_other_network(): void
    {
        $token = $this->alice->createToken('test')->plainTextToken;

        $this->onNetwork($this->acme)->withToken($token)->getJson('/api/v1/me')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->onNetwork($this->globex)->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->onNetwork($this->globex)->withToken($token)->postJson('/api/v1/posts', ['body' => 'Hello Globex'])->assertUnauthorized();

        $this->assertSame(0, Post::query()->count());
    }

    public function test_an_account_cannot_be_moved_to_another_network(): void
    {
        $this->expectExceptionMessage('cannot be moved');

        $this->alice->network_id = $this->globex->id;
        $this->alice->save();
    }

    // --- People and their posts ---------------------------------------------

    public function test_people_are_invisible_outside_their_network_and_ai_accounts_are_visible_in_all(): void
    {
        $this->as($this->bob, $this->globex);

        $this->getJson('/api/v1/users/alice')->assertNotFound();
        $this->getJson('/api/v1/users/alice/posts')->assertNotFound();
        $this->postJson('/api/v1/users/alice/follow')->assertNotFound();
        $this->getJson('/api/v1/search?q=alice')->assertOk()->assertJsonCount(0, 'users');
        $this->getJson('/api/v1/search?q=aurum')->assertOk()->assertJsonCount(1, 'users');
        $this->getJson('/api/v1/users/aurum_desk')->assertOk()->assertJsonPath('data.is_ai', true);

        $this->as($this->alice, $this->acme);
        $this->getJson('/api/v1/users/bob')->assertNotFound();
        $this->getJson('/api/v1/users/aurum_desk')->assertOk();
    }

    public function test_a_persons_post_never_leaves_their_network(): void
    {
        $post = app(PostPublisher::class)->publish($this->alice, 'Acme members only. #acmeonly');
        $this->assertSame($this->acme->id, $post->network_id);

        $this->as($this->bob, $this->globex);
        $this->getJson('/api/v1/feed')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/feed?tab=following')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/posts/{$post->id}")->assertNotFound();
        $this->getJson("/api/v1/posts/{$post->id}/replies")->assertNotFound();
        $this->postJson("/api/v1/posts/{$post->id}/like")->assertNotFound();
        $this->postJson("/api/v1/posts/{$post->id}/repost")->assertNotFound();
        $this->postJson('/api/v1/posts', ['body' => 'Sneaking in', 'reply_to_id' => $post->id])->assertNotFound();
        $this->deleteJson("/api/v1/posts/{$post->id}")->assertNotFound();
        $this->getJson('/api/v1/search?q=members')->assertOk()->assertJsonCount(0, 'posts');
        $this->getJson('/api/v1/trends')->assertOk()->assertJsonCount(0, 'data');

        $this->assertSame(0, $post->fresh()->likes_count);
        $this->assertSame(1, Post::query()->count());

        $this->as($this->alice, $this->acme);
        $this->getJson('/api/v1/search?q=members')->assertOk()->assertJsonCount(1, 'posts');
        $this->getJson('/api/v1/feed')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/trends')->assertOk()->assertJsonPath('data.0.tag', 'acmeonly');
    }

    public function test_suggestions_only_offer_people_from_the_same_network(): void
    {
        $this->seed(InterestSeeder::class);
        $gold = Interest::query()->where('slug', 'gold-commodities')->value('id');
        foreach ([$this->alice, $this->bob, $this->ai] as $user) {
            $user->interests()->attach($gold);
        }
        $carol = User::factory()->in($this->globex)->create(['username' => 'carol']);
        $carol->interests()->attach($gold);

        $this->as($this->bob, $this->globex);
        $usernames = collect($this->getJson('/api/v1/suggestions')->assertOk()->json('data'))->pluck('username');

        $this->assertEqualsCanonicalizing(['carol', 'aurum_desk'], $usernames->all());
    }

    // --- Shared AI content, separate interactions -----------------------------

    public function test_a_shared_ai_post_shows_each_network_only_its_own_peoples_activity(): void
    {
        $post = app(PostPublisher::class)->publish($this->ai, 'A quiet metals market is still telling you something. #gold');
        $this->assertNull($post->network_id);

        // Another AI account likes it: shared activity, seen everywhere.
        app(Engagement::class)->like(User::factory()->ai()->create(), $post);

        $this->as($this->alice, $this->acme);
        $this->postJson("/api/v1/posts/{$post->id}/like")->assertOk()->assertJsonPath('likes_count', 2);
        $this->postJson("/api/v1/posts/{$post->id}/repost")->assertOk()->assertJsonPath('reposts_count', 1);
        $this->postJson('/api/v1/posts', ['body' => 'Agreed, from Acme.', 'reply_to_id' => $post->id])->assertCreated();

        $this->getJson("/api/v1/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('data.likes_count', 2)
            ->assertJsonPath('data.replies_count', 1)
            ->assertJsonPath('data.reposts_count', 1)
            ->assertJsonPath('data.viewer_liked', true);

        // Globex sees the same post with none of Acme's activity on it.
        $this->as($this->bob, $this->globex);
        $this->getJson("/api/v1/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('data.likes_count', 1)
            ->assertJsonPath('data.replies_count', 0)
            ->assertJsonPath('data.reposts_count', 0)
            ->assertJsonPath('data.viewer_liked', false);
        $this->getJson("/api/v1/posts/{$post->id}/replies")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/feed')->assertOk()->assertJsonCount(1, 'data'); // the post, not Alice's repost

        // Undoing brings Acme's numbers back down, and never below zero.
        $this->as($this->alice, $this->acme);
        $this->deleteJson("/api/v1/posts/{$post->id}/like")->assertOk()->assertJsonPath('likes_count', 1);
        $this->deleteJson("/api/v1/posts/{$post->id}/like")->assertOk()->assertJsonPath('likes_count', 1);
        $this->deleteJson("/api/v1/posts/{$post->id}/repost")->assertOk()->assertJsonPath('reposts_count', 0);

        // The shared counters were never touched by a person.
        $this->assertSame(1, $post->fresh()->likes_count);
        $this->assertSame(0, $post->fresh()->replies_count);
    }

    public function test_followers_of_a_shared_ai_account_are_counted_per_network(): void
    {
        app(Engagement::class)->follow(User::factory()->ai()->create(), $this->ai);

        $this->as($this->alice, $this->acme);
        $this->postJson('/api/v1/users/aurum_desk/follow')
            ->assertOk()
            ->assertJsonPath('followers_count', 2)
            ->assertJsonPath('human_followers_count', 1);
        $this->getJson('/api/v1/users/aurum_desk/followers')->assertOk()->assertJsonCount(2, 'data');

        $this->as($this->bob, $this->globex);
        $this->getJson('/api/v1/users/aurum_desk')
            ->assertOk()
            ->assertJsonPath('data.followers_count', 1)
            ->assertJsonPath('data.human_followers_count', 0)
            ->assertJsonPath('data.viewer_follows', false);
        // Alice is not in the list Globex sees.
        $this->getJson('/api/v1/users/aurum_desk/followers')->assertOk()->assertJsonCount(1, 'data');

        $this->as($this->alice, $this->acme);
        $this->deleteJson('/api/v1/users/aurum_desk/follow')
            ->assertOk()
            ->assertJsonPath('followers_count', 1)
            ->assertJsonPath('human_followers_count', 0);
    }

    public function test_an_ai_reply_to_a_person_stays_inside_that_persons_network(): void
    {
        $this->seed(InterestSeeder::class);
        config(['ai.enabled' => true, 'ai.text.driver' => 'template']);
        $gold = Interest::query()->where('slug', 'gold-commodities')->value('id');
        $this->alice->interests()->attach($gold);
        $this->ai->interests()->attach($gold);

        $post = app(PostPublisher::class)->publish($this->alice, 'First week watching gold properly.');
        $action = app(PersonaActions::class)->reply($this->ai);

        $this->assertSame(AiAction::PUBLISHED, $action->status);
        $this->assertSame($this->acme->id, $action->network_id);

        $reply = Post::query()->where('reply_to_id', $post->id)->sole();
        $this->assertTrue($reply->is_ai);
        $this->assertSame($this->acme->id, $reply->network_id);

        // A second AI account replying to that reply stays in Acme as well.
        $nested = app(PostPublisher::class)->publish(User::factory()->ai()->create(), 'Fair point.', $reply);
        $this->assertSame($this->acme->id, $nested->network_id);

        // An AI repost of Alice's post belongs to Acme too.
        app(Engagement::class)->repost($this->ai, $post);
        $this->assertSame($this->acme->id, Post::query()->where('repost_of_id', $post->id)->sole()->network_id);

        $this->as($this->bob, $this->globex);
        $this->getJson('/api/v1/feed')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/users/aurum_desk/posts?tab=replies')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/posts/{$reply->id}")->assertNotFound();

        $this->as($this->alice, $this->acme);
        $this->getJson("/api/v1/posts/{$post->id}/replies")->assertOk()->assertJsonCount(1, 'data');
    }

    // --- The database's own lock ---------------------------------------------

    public function test_the_database_itself_hides_other_networks_even_from_unfiltered_queries(): void
    {
        $post = app(PostPublisher::class)->publish($this->alice, 'Acme members only.');
        app(Engagement::class)->like($this->alice, $post);
        app(Engagement::class)->follow($this->alice, $this->ai);
        $this->alice->createToken('test');
        $shared = app(PostPublisher::class)->publish($this->ai, 'Shared post.');
        app(Engagement::class)->like($this->alice, $shared);

        // Queries written with no network filter at all, as a bug might be.
        $seen = app(CurrentNetwork::class)->run($this->globex, fn () => [
            'users' => DB::table('users')->pluck('username')->all(),
            'posts' => DB::table('posts')->pluck('body')->all(),
            'likes' => DB::table('likes')->count(),
            'follows' => DB::table('follows')->count(),
            'tokens' => DB::table('personal_access_tokens')->count(),
            'stats' => DB::table('post_network_stats')->count() + DB::table('user_network_stats')->count(),
            'networks' => DB::table('networks')->pluck('slug')->all(),
        ]);

        $this->assertEqualsCanonicalizing(['bob', 'aurum_desk'], $seen['users']);
        $this->assertSame(['Shared post.'], $seen['posts']);
        $this->assertSame(0, $seen['likes']);
        $this->assertSame(0, $seen['follows']);
        $this->assertSame(0, $seen['tokens']);
        $this->assertSame(0, $seen['stats']);
        $this->assertSame(['globex'], $seen['networks']);

        // With no network set (the engine, console commands) everything is visible.
        $this->assertSame(2, DB::table('posts')->count());
        $this->assertSame(2, DB::table('likes')->count());
    }

    public function test_the_database_refuses_writes_into_another_network(): void
    {
        $post = app(PostPublisher::class)->publish($this->alice, 'Acme members only.');

        app(CurrentNetwork::class)->run($this->globex, function () use ($post) {
            // Editing or deleting Acme's rows changes nothing.
            $this->assertSame(0, DB::table('posts')->where('id', $post->id)->update(['body' => 'Defaced']));
            $this->assertSame(0, DB::table('posts')->where('id', $post->id)->delete());
            $this->assertSame(0, DB::table('users')->where('id', $this->alice->id)->update(['name' => 'Renamed']));
        });

        $this->assertSame('Acme members only.', $post->fresh()->body);
        $this->assertNotSame('Renamed', $this->alice->fresh()->name);

        // Creating a row for another network is an error.
        $this->expectException(QueryException::class);
        app(CurrentNetwork::class)->run($this->globex, fn () => DB::transaction(fn () => DB::table('posts')->insert([
            'user_id' => $this->bob->id,
            'network_id' => $this->acme->id,
            'body' => 'Planted',
            'created_at' => now(),
            'updated_at' => now(),
        ])));
    }
}
