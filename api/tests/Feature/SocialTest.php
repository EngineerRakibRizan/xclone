<?php

namespace Tests\Feature;

use App\Models\Interest;
use App\Models\Post;
use App\Models\User;
use App\Social\Engagement;
use App\Social\PostPublisher;
use Database\Seeders\InterestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SocialTest extends TestCase
{
    use RefreshDatabase;

    public function test_following_updates_counts_and_separates_people_from_ai_followers(): void
    {
        $target = User::factory()->create(['username' => 'target']);
        $human = User::factory()->create();
        $ai = User::factory()->ai()->create();

        Sanctum::actingAs($human);
        $this->postJson('/api/v1/users/target/follow')
            ->assertOk()
            ->assertJsonPath('following', true)
            ->assertJsonPath('followers_count', 1)
            ->assertJsonPath('human_followers_count', 1);

        // Following twice changes nothing.
        $this->postJson('/api/v1/users/target/follow')->assertJsonPath('followers_count', 1);

        // AI accounts act through the engine, never through the API.
        app(Engagement::class)->follow($ai, $target);
        $this->getJson('/api/v1/users/target')
            ->assertJsonPath('data.followers_count', 2)
            ->assertJsonPath('data.human_followers_count', 1);

        $this->getJson('/api/v1/users/target')
            ->assertJsonPath('data.viewer_follows', true)
            ->assertJsonPath('data.follows_viewer', false);

        $this->deleteJson('/api/v1/users/target/follow')
            ->assertJsonPath('following', false)
            ->assertJsonPath('followers_count', 1)
            ->assertJsonPath('human_followers_count', 0);

        $this->assertSame(0, $human->fresh()->following_count);
    }

    public function test_a_user_cannot_follow_themselves(): void
    {
        $user = User::factory()->create(['username' => 'solo']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/users/solo/follow')->assertUnprocessable();
    }

    public function test_the_following_feed_only_shows_followed_accounts_and_the_viewer(): void
    {
        $viewer = User::factory()->create();
        $followed = User::factory()->create();
        $stranger = User::factory()->create();
        DB::table('follows')->insert(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);

        $mine = Post::factory()->create(['user_id' => $viewer->id]);
        $theirs = Post::factory()->create(['user_id' => $followed->id]);
        Post::factory()->create(['user_id' => $stranger->id]);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/v1/feed?tab=following')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $theirs->id)
            ->assertJsonPath('data.1.id', $mine->id);

        $this->getJson('/api/v1/feed')->assertJsonCount(3, 'data');
    }

    public function test_people_only_hides_ai_posts_and_reposts_of_ai_posts(): void
    {
        $ai = User::factory()->ai()->create();
        $human = User::factory()->create();
        $viewer = User::factory()->create();

        $aiPost = Post::factory()->create(['user_id' => $ai->id]);
        $humanPost = Post::factory()->create(['user_id' => $human->id]);
        Post::create(['user_id' => $human->id, 'repost_of_id' => $aiPost->id]);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/v1/feed')->assertJsonCount(3, 'data');

        $this->getJson('/api/v1/feed?people_only=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $humanPost->id);
    }

    public function test_replies_stay_out_of_the_home_feed(): void
    {
        $post = Post::factory()->create();
        Post::factory()->create(['reply_to_id' => $post->id, 'root_id' => $post->id]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/feed')->assertJsonCount(1, 'data');
    }

    public function test_the_feed_paginates_with_a_cursor(): void
    {
        Post::factory()->count(25)->create(['user_id' => User::factory()->create()->id]);
        Sanctum::actingAs(User::factory()->create());

        $first = $this->getJson('/api/v1/feed')->assertOk()->assertJsonCount(20, 'data');
        $cursor = $first->json('meta.next_cursor');
        $this->assertNotNull($cursor);

        $this->getJson('/api/v1/feed?cursor='.$cursor)
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.next_cursor', null);
    }

    public function test_interests_can_be_saved_and_drive_suggestions(): void
    {
        $this->seed(InterestSeeder::class);
        $gold = Interest::query()->where('slug', 'gold-commodities')->firstOrFail();

        $viewer = User::factory()->create(['onboarded_at' => null]);
        $popular = User::factory()->create(['followers_count' => 500]);
        $goldFan = User::factory()->ai()->create(['followers_count' => 3]);
        $goldFan->interests()->attach($gold);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/v1/interests')->assertOk()->assertJsonCount(11, 'data');

        $this->putJson('/api/v1/me/interests', ['interests' => ['gold-commodities', 'forex']])
            ->assertOk()
            ->assertJsonPath('data.interests', ['gold-commodities', 'forex']);

        $this->putJson('/api/v1/me/interests', ['interests' => ['not-a-topic']])->assertUnprocessable();

        // Shared interest outranks raw follower count.
        $this->getJson('/api/v1/suggestions')
            ->assertOk()
            ->assertJsonPath('data.0.id', $goldFan->id)
            ->assertJsonPath('data.0.is_ai', true)
            ->assertJsonPath('data.1.id', $popular->id);

        $this->getJson('/api/v1/suggestions?people_only=1')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $popular->id);

        $this->patchJson('/api/v1/me', ['onboarded' => true])->assertJsonPath('data.onboarded', true);
    }

    public function test_trends_report_how_much_of_a_topic_comes_from_people(): void
    {
        $human = User::factory()->create();
        $ai = User::factory()->ai()->create();

        Sanctum::actingAs($human);
        $this->postJson('/api/v1/posts', ['body' => 'Morning #gold'])->assertCreated();
        app(PostPublisher::class)->publish($ai, 'Session notes #gold #forex');
        app(PostPublisher::class)->publish($ai, 'More on #gold');

        $this->getJson('/api/v1/trends')
            ->assertOk()
            ->assertJsonPath('data.0.tag', 'gold')
            ->assertJsonPath('data.0.posts_count', 3)
            ->assertJsonPath('data.0.people_posts_count', 1)
            ->assertJsonPath('data.0.ai_posts_count', 2)
            ->assertJsonPath('data.1.tag', 'forex');
    }

    public function test_search_finds_accounts_and_posts(): void
    {
        $user = User::factory()->create(['name' => 'Aurum Desk', 'username' => 'aurum_desk']);
        Post::factory()->create(['user_id' => $user->id, 'body' => 'Copper demand looks firm']);
        Post::factory()->create(['body' => '100% unrelated']);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/search?q=AURUM')
            ->assertOk()->assertJsonCount(1, 'users')->assertJsonCount(0, 'posts');

        $this->getJson('/api/v1/search?q=copper')
            ->assertOk()->assertJsonCount(0, 'users')->assertJsonCount(1, 'posts');

        // % is treated as a literal character, not a wildcard.
        $this->getJson('/api/v1/search?q='.urlencode('0%'))->assertJsonCount(1, 'posts');
        $this->getJson('/api/v1/search?q='.urlencode('%%'))->assertJsonCount(0, 'posts');
    }

    public function test_profile_details_and_avatar_can_be_updated(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', ['bio' => 'Gold, mostly.', 'website' => 'https://example.com'])
            ->assertOk()->assertJsonPath('data.bio', 'Gold, mostly.');

        $this->patchJson('/api/v1/me', ['website' => 'javascript:alert(1)'])->assertUnprocessable();

        $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->image('me.png', 400, 400)], ['Accept' => 'application/json'])
            ->assertOk();

        $path = $user->fresh()->avatar_path;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);

        $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->create('notes.pdf', 50, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable();
    }

    public function test_profile_tabs_separate_posts_replies_and_likes(): void
    {
        $user = User::factory()->create(['username' => 'tabs']);
        $post = Post::factory()->create(['user_id' => $user->id]);
        $other = Post::factory()->create();
        $reply = Post::factory()->create(['user_id' => $user->id, 'reply_to_id' => $other->id, 'root_id' => $other->id]);
        DB::table('likes')->insert(['user_id' => $user->id, 'post_id' => $other->id]);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/users/tabs/posts')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $post->id);
        $this->getJson('/api/v1/users/tabs/posts?tab=replies')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $reply->id);
        $this->getJson('/api/v1/users/tabs/posts?tab=likes')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->id);
        $this->getJson('/api/v1/users/tabs/followers')->assertOk()->assertJsonCount(0, 'data');
    }
}
