<?php

namespace Tests\Feature;

use App\Ai\Persona\Habits;
use App\Ai\Persona\PersonaFactory;
use App\Ai\Safety\StyleCheck;
use App\Ai\Text\GenerationRequest;
use App\Ai\Text\Prompts;
use App\Models\Event;
use App\Models\Network;
use App\Models\PlatformAdmin;
use App\Models\Post;
use App\Models\User;
use App\Networks\NetworkProvisioner;
use App\Networks\NetworkTransfer;
use App\Social\PostPublisher;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Passwords the platform owner sets for a business's team, the Today's News
 * panel, and views and bookmarks on posts.
 */
class NewsViewsPasswordsTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    private Network $cera;

    private Network $xyz;

    private User $member;

    private User $other;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InterestSeeder::class);
        Storage::fake('public');
        Mail::fake();
        $this->owner = PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@socielbar.com', 'password' => 'a-long-dashboard-password']);

        $provisioner = app(NetworkProvisioner::class);
        $this->cera = $provisioner->create('CeraWealth')['network'];
        $this->xyz = $provisioner->create('XYZ Trading')['network'];

        $person = fn (Network $network, string $role = 'user') => User::factory()->in($network)->create(['birthdate' => '1990-01-01', 'role' => $role]);
        $this->member = $person($this->cera);
        $this->other = $person($this->cera);
        $this->outsider = $person($this->xyz);
    }

    private function as(User $user, ?Network $at = null): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user)->withHeader('X-Network', ($at ?? Network::find($user->network_id))->slug);
    }

    private function asOwner(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('X-Network', '')->withToken($this->owner->createToken('dashboard')->plainTextToken);
    }

    private function asNobody(Network $at): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('X-Network', $at->slug)->withHeader('Authorization', '');
    }

    private function write(User $author, string $body, ?Post $parent = null, ?Event $event = null): Post
    {
        return app(PostPublisher::class)->publish($author, $body, $parent, 'everyone', $event);
    }

    private function headline(string $title, string $topic = 'business-economics', int $hoursAgo = 2): Event
    {
        return Event::create([
            'kind' => Event::NEWS, 'interest_slug' => $topic, 'title' => $title, 'source' => 'Example Wire',
            'url' => 'https://example.com/'.md5($title), 'dedupe_key' => 'news:'.md5($title), 'occurred_at' => now()->subHours($hoursAgo),
        ]);
    }

    // --- Passwords ---------------------------------------------------------------

    public function test_the_owner_adds_a_team_member_with_a_password_and_they_sign_in_at_once(): void
    {
        $team = $this->asOwner()->postJson("/api/admin/v1/networks/{$this->cera->id}/staff", [
            'email' => 'boss@cerawealth.com', 'name' => 'Dana', 'role' => 'network_admin', 'password' => 'opening-night-42',
        ])->assertCreated()->json('data.staff');

        // Ready straight away: nothing to accept, nothing emailed.
        $this->assertFalse($team[0]['pending']);
        $this->assertSame(0, DB::table('email_tokens')->count());

        $this->asNobody($this->cera)->postJson('/api/v1/auth/login', ['login' => 'boss@cerawealth.com', 'password' => 'opening-night-42'])
            ->assertOk()->assertJsonPath('user.role', 'network_admin');
        // The same email and password mean nothing at another business's address.
        $this->asNobody($this->xyz)->postJson('/api/v1/auth/login', ['login' => 'boss@cerawealth.com', 'password' => 'opening-night-42'])->assertStatus(422);

        // Without a password the invitation goes out as before.
        $invited = $this->asOwner()->postJson("/api/admin/v1/networks/{$this->cera->id}/staff", ['email' => 'ops@cerawealth.com', 'role' => 'operator'])
            ->assertCreated()->json('data.staff');
        $this->assertTrue(collect($invited)->firstWhere('email', 'ops@cerawealth.com')['pending']);
        $this->assertSame(1, DB::table('email_tokens')->count());

        $this->asOwner()->postJson("/api/admin/v1/networks/{$this->cera->id}/staff", ['email' => 'x@cerawealth.com', 'role' => 'operator', 'password' => 'short'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_the_owner_sets_a_new_password_for_an_administrator_and_old_sessions_end(): void
    {
        [$admin] = app(NetworkProvisioner::class)->addAdministrator($this->cera, 'boss@cerawealth.com', 'Dana');
        $this->assertNull($admin->fresh()->email_verified_at);
        $old = $admin->createToken('web')->plainTextToken;

        $url = "/api/admin/v1/networks/{$this->cera->id}/staff/{$admin->id}/password";
        $team = $this->asOwner()->putJson($url, ['password' => 'a-fresh-password-9'])->assertOk()->json('data.staff');

        $this->assertFalse($team[0]['pending']);
        $this->assertTrue(Hash::check('a-fresh-password-9', $admin->fresh()->password));
        $this->assertSame(0, $admin->tokens()->count());
        $this->assertSame(0, DB::table('email_tokens')->where('user_id', $admin->id)->count());
        $this->asNobody($this->cera)->withToken($old)->getJson('/api/v1/me')->assertUnauthorized();
        $this->asNobody($this->cera)->postJson('/api/v1/auth/login', ['login' => 'boss@cerawealth.com', 'password' => 'a-fresh-password-9'])->assertOk();

        // Only the team's passwords, only in that network, only by the owner.
        $this->asOwner()->putJson("/api/admin/v1/networks/{$this->cera->id}/staff/{$this->member->id}/password", ['password' => 'a-fresh-password-9'])->assertNotFound();
        $this->asOwner()->putJson("/api/admin/v1/networks/{$this->xyz->id}/staff/{$admin->id}/password", ['password' => 'a-fresh-password-9'])->assertNotFound();
        $this->asOwner()->putJson($url, ['password' => 'short'])->assertStatus(422);
        $this->as($admin->fresh())->putJson($url, ['password' => 'a-fresh-password-9'])->assertUnauthorized();
    }

    public function test_a_new_network_can_start_with_an_administrator_who_already_has_a_password(): void
    {
        $this->asOwner()->postJson('/api/admin/v1/networks', [
            'name' => 'Orbit Markets', 'admin_email' => 'lead@orbit.com', 'admin_password' => 'orbit-opening-77',
        ])->assertCreated()->assertJsonPath('admin_ready', true)->assertJsonPath('admin_invited', false);

        $orbit = Network::query()->where('slug', 'orbitmarkets')->firstOrFail();
        $this->asNobody($orbit)->postJson('/api/v1/auth/login', ['login' => 'lead@orbit.com', 'password' => 'orbit-opening-77'])
            ->assertOk()->assertJsonPath('user.role', 'network_admin');
    }

    public function test_anyone_changes_their_own_password_with_the_current_one(): void
    {
        $this->member->forceFill(['password' => 'the-old-password'])->save();
        $elsewhere = $this->member->createToken('phone');

        $this->as($this->member)->putJson('/api/v1/me/password', ['current_password' => 'not-it', 'password' => 'the-new-password'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->as($this->member)->putJson('/api/v1/me/password', ['current_password' => 'the-old-password', 'password' => 'the-old-password'])
            ->assertStatus(422)->assertJsonValidationErrors('password');

        $this->as($this->member)->putJson('/api/v1/me/password', ['current_password' => 'the-old-password', 'password' => 'the-new-password'])->assertOk();

        $this->assertTrue(Hash::check('the-new-password', $this->member->fresh()->password));
        $this->assertNull($elsewhere->accessToken->fresh());
    }

    // --- Today's News ------------------------------------------------------------

    public function test_todays_news_lists_the_stories_with_the_most_posts_about_them(): void
    {
        $shared = app(PersonaFactory::class)->create(4)->all();
        $rates = $this->headline('Central bank holds rates', 'business-economics', 30);
        $derby = $this->headline('Late header settles the derby', 'football-sports', 5);
        $quiet = $this->headline('A story nobody posted about');
        $old = $this->headline('Last week, long forgotten', 'business-economics', 24 * 6);

        $first = $this->write($shared[0], 'Holding is a decision too.', null, $rates);
        $this->write($shared[1], 'patience is doing a lot of work there', null, $rates);
        $this->write($this->member, 'Depends who you ask.', $first);
        $this->write($this->other, 'Fair.', Post::query()->latest('id')->first());
        $this->write($shared[2], 'Set pieces again.', null, $derby);
        $this->write($shared[3], 'old news', null, $old);
        // A repost is not another post about the story.
        app(\App\Social\Engagement::class)->repost($this->member, $first);

        $stories = $this->as($this->member)->getJson('/api/v1/news?limit=5')->assertOk()->json('data');

        $this->assertSame(['Central bank holds rates', 'Late header settles the derby'], array_column($stories, 'title'));
        $this->assertSame(4, $stories[0]['posts_count']);
        $this->assertSame('Business & economics', $stories[0]['topic']);
        $this->assertSame('Example Wire', $stories[0]['source']);
        $this->assertEqualsCanonicalizing([$shared[0]->username, $shared[1]->username], array_column($stories[0]['voices'], 'username'));
        $this->assertNotContains($quiet->title, array_column($stories, 'title'));

        // Another business sees the shared profiles' posts, and none of this one's replies.
        Cache::flush();
        $elsewhere = $this->as($this->outsider)->getJson('/api/v1/news')->assertOk()->json('data');
        $this->assertSame(2, $elsewhere[0]['posts_count']);

        // The story's own page: what it is, and the posts that started threads about it.
        $this->as($this->member)->getJson("/api/v1/news/{$rates->id}")->assertOk()
            ->assertJsonPath('data.posts_count', 4)->assertJsonPath('data.url', $rates->url);
        $posts = $this->as($this->member)->getJson("/api/v1/news/{$rates->id}/posts")->assertOk()->json('data');
        $this->assertSame(['patience is doing a lot of work there', 'Holding is a decision too.'], array_column($posts, 'body'));
        $this->assertSame($rates->id, $posts[0]['event']['id']);

        $this->as($this->member)->getJson('/api/v1/news/999999')->assertNotFound();
    }

    // --- Views and bookmarks -----------------------------------------------------

    public function test_a_post_counts_a_view_once_per_member_and_only_inside_their_network(): void
    {
        [$shared] = app(PersonaFactory::class)->create(1)->all();
        $sharedPost = $this->write($shared, 'Seen by every business.');
        $own = $this->write($this->member, 'Seen in CeraWealth.');
        $views = fn (User $viewer, Post $post) => $this->as($viewer)->getJson("/api/v1/posts/{$post->id}")->assertOk()->json('data.views_count');

        $this->as($this->other)->postJson('/api/v1/posts/views', ['ids' => [$sharedPost->id, $own->id, $own->id]])->assertOk()->assertJsonPath('counted', 2);
        // Scrolling past again does not count again, and an author's look at their own post never does.
        $this->as($this->other)->postJson('/api/v1/posts/views', ['ids' => [$sharedPost->id, $own->id]])->assertOk()->assertJsonPath('counted', 0);
        $this->as($this->member)->postJson('/api/v1/posts/views', ['ids' => [$sharedPost->id, $own->id]])->assertOk()->assertJsonPath('counted', 1);

        $this->assertSame(1, $views($this->other, $own));
        $this->assertSame(2, $views($this->other, $sharedPost));

        // The other business has its own count for the shared post, and cannot reach the first one's post at all.
        $this->as($this->outsider)->postJson('/api/v1/posts/views', ['ids' => [$sharedPost->id, $own->id]])->assertOk()->assertJsonPath('counted', 1);
        $this->assertSame(1, $views($this->outsider, $sharedPost));
        $this->assertSame(2, $views($this->member, $sharedPost));
        $this->as($this->outsider)->getJson("/api/v1/posts/{$own->id}")->assertNotFound();

        // Seeing a repost is seeing the original.
        app(\App\Social\Engagement::class)->repost($this->member, $sharedPost);
        $repost = Post::query()->where('repost_of_id', $sharedPost->id)->firstOrFail();
        Cache::flush();
        $this->as($this->other)->postJson('/api/v1/posts/views', ['ids' => [$repost->id]])->assertOk()->assertJsonPath('counted', 1);
        $this->assertSame(3, $views($this->other, $sharedPost));

        $this->as($this->other)->postJson('/api/v1/posts/views', ['ids' => []])->assertStatus(422);
    }

    public function test_bookmarks_are_private_and_listed_most_recent_first(): void
    {
        $one = $this->write($this->other, 'First worth keeping.');
        $two = $this->write($this->other, 'Second worth keeping.');
        $theirs = $this->write($this->outsider, 'In another business.');

        $this->as($this->member)->postJson("/api/v1/posts/{$one->id}/bookmark")->assertOk()->assertJsonPath('bookmarked', true);
        $this->as($this->member)->postJson("/api/v1/posts/{$two->id}/bookmark")->assertOk();
        $this->as($this->member)->postJson("/api/v1/posts/{$two->id}/bookmark")->assertOk();
        $this->as($this->member)->postJson("/api/v1/posts/{$theirs->id}/bookmark")->assertNotFound();

        $saved = $this->as($this->member)->getJson('/api/v1/bookmarks')->assertOk();
        $this->assertSame([$two->id, $one->id], array_column($saved->json('data'), 'id'));
        $this->assertTrue($saved->json('data.0.viewer_bookmarked'));
        $this->assertNull($saved->json('meta.next_cursor'));

        // Nobody else sees them, on the post or in their own list.
        $this->as($this->other)->getJson('/api/v1/bookmarks')->assertOk()->assertJsonCount(0, 'data');
        $this->as($this->other)->getJson("/api/v1/posts/{$one->id}")->assertOk()->assertJsonPath('data.viewer_bookmarked', false);

        $this->as($this->member)->deleteJson("/api/v1/posts/{$two->id}/bookmark")->assertOk()->assertJsonPath('bookmarked', false);
        $this->as($this->member)->getJson('/api/v1/bookmarks')->assertOk()->assertJsonCount(1, 'data');

        // A deleted post drops out of the list.
        app(PostPublisher::class)->delete($one);
        $this->as($this->member)->getJson('/api/v1/bookmarks')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_long_list_of_bookmarks_comes_in_pages(): void
    {
        $ids = [];
        foreach (range(1, 23) as $n) {
            $ids[] = $id = $this->write($this->other, "Keep number {$n}.")->id;
            DB::table('bookmarks')->insert(['user_id' => $this->member->id, 'post_id' => $id, 'created_at' => now()]);
        }

        $first = $this->as($this->member)->getJson('/api/v1/bookmarks')->assertOk();
        $this->assertCount(20, $first->json('data'));
        $this->assertSame(end($ids), $first->json('data.0.id'));

        $rest = $this->as($this->member)->getJson('/api/v1/bookmarks?cursor='.$first->json('meta.next_cursor'))->assertOk();
        $this->assertSame([$ids[2], $ids[1], $ids[0]], array_column($rest->json('data'), 'id'));
        $this->assertNull($rest->json('meta.next_cursor'));
    }

    public function test_moving_members_to_another_network_leaves_no_bookmark_or_view_across_the_line(): void
    {
        $staying = $this->write($this->other, 'Stays in CeraWealth.');
        $moving = $this->write($this->member, 'Moves with its author.');
        DB::table('bookmarks')->insert([
            ['user_id' => $this->member->id, 'post_id' => $staying->id, 'created_at' => now()],
            ['user_id' => $this->other->id, 'post_id' => $moving->id, 'created_at' => now()],
            ['user_id' => $this->member->id, 'post_id' => $moving->id, 'created_at' => now()],
        ]);
        $this->as($this->other)->postJson('/api/v1/posts/views', ['ids' => [$moving->id]])->assertOk();

        // Only the one member moves.
        $this->other->forceFill(['role' => 'network_admin'])->save();
        app(NetworkTransfer::class)->move($this->cera, $this->xyz, 'members');

        $this->assertSame($this->xyz->id, $this->member->fresh()->network_id);
        $this->assertSame([[$this->member->id, $moving->id]], DB::table('bookmarks')->get()->map(fn ($row) => [$row->user_id, $row->post_id])->all());
        $this->assertSame(0, DB::table('post_view_counts')->count());
    }

    // --- How posts are laid out ----------------------------------------------------

    public function test_posts_come_in_more_than_one_layout_and_the_writer_is_told_which(): void
    {
        $factory = app(PersonaFactory::class);
        [$terse] = $factory->create(1)->all();
        $terse->forceFill(['ai_profile' => [...$terse->ai_profile, 'habits' => [...Habits::of($terse), 'length' => 'terse']]])->save();
        [$long] = $factory->create(1)->all();
        $long->forceFill(['ai_profile' => [...$long->ai_profile, 'habits' => [...Habits::of($long), 'length' => 'long']]])->save();

        $spread = fn (User $profile, bool $reaction = false) => array_count_values(array_map(fn ($roll) => Habits::layoutFor($profile, $reaction, $roll), range(0, 99)));

        // Mostly one line, and a profile that writes at length breaks its posts up more.
        $this->assertGreaterThan(60, $spread($terse)['line']);
        $this->assertArrayNotHasKey('long', $spread($terse));
        $this->assertGreaterThan(20, $spread($long)['long']);
        $this->assertLessThan(50, $spread($long)['line']);
        // A reaction to a headline is a line or two, never a list.
        $this->assertSame(['break', 'line'], collect($spread($long, true))->keys()->sort()->values()->all());

        $prompt = Prompts::user(new GenerationRequest($long, 'forex', kind: 'opinion'));
        $this->assertStringContainsString('Layout: ', $prompt);
        $this->assertStringContainsString('Follow the layout line in the request exactly', Prompts::system());
    }

    public function test_a_broken_line_or_a_short_list_reads_as_a_post_but_a_document_does_not(): void
    {
        [$profile] = app(PersonaFactory::class)->create(1)->all();
        $profile->forceFill(['ai_profile' => [...$profile->ai_profile, 'habits' => [...Habits::of($profile), 'emoji' => 'never']]])->save();

        foreach ([
            "Everyone wants the shortcut.\n\nthere isn't one",
            "Things worth doing less of:\n\n- checking prices before breakfast\n- arguing with strangers\n- trusting round numbers",
            "The plan made on a calm day is the one to trust. Not the one made mid-panic.\n\nThat goes for most things, and it is the hardest rule to keep.",
        ] as $fine) {
            $this->assertNull(StyleCheck::tell($fine, $profile), $fine);
        }

        foreach ([
            "**Key points**\n\nMarkets moved.",
            "1. Supply\n2. Demand\n3. Timing",
            "One.\n\nTwo.\n\nThree.\n\nFour.",
            "A list:\n\n- a\n- b\n- c\n- d\n- e",
            "• first\n• second",
        ] as $document) {
            $this->assertNotNull(StyleCheck::tell($document, $profile), $document);
        }
    }
}
