<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PostTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_post_and_hashtags_are_indexed(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/posts', ['body' => 'Watching #Gold and #forex today. #gold'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Watching #Gold and #forex today. #gold')
            ->assertJsonPath('data.author.username', $user->username)
            ->assertJsonPath('data.is_ai', false);

        $this->assertSame(1, $user->fresh()->posts_count);
        $this->assertEqualsCanonicalizing(['gold', 'forex'], DB::table('hashtags')->pluck('tag')->all());
        $this->assertDatabaseCount('hashtag_post', 2);
    }

    public function test_empty_and_overlong_posts_are_refused(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/posts', ['body' => '   '])->assertUnprocessable();
        $this->postJson('/api/v1/posts', ['body' => str_repeat('a', config('xclone.post_max_length') + 1)])
            ->assertUnprocessable();
    }

    public function test_replies_are_threaded_and_counted(): void
    {
        $author = User::factory()->create();
        $post = Post::factory()->create(['user_id' => $author->id]);
        Sanctum::actingAs(User::factory()->create());

        $reply = $this->postJson('/api/v1/posts', ['body' => 'Agreed.', 'reply_to_id' => $post->id])
            ->assertCreated()
            ->assertJsonPath('data.reply_to_id', $post->id)
            ->assertJsonPath('data.reply_to_username', $author->username)
            ->json('data');

        $this->assertSame(1, $post->fresh()->replies_count);

        $this->getJson("/api/v1/posts/{$post->id}/replies")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $reply['id']);

        $this->getJson("/api/v1/posts/{$reply['id']}")
            ->assertOk()->assertJsonPath('ancestors.0.id', $post->id);
    }

    public function test_the_author_can_limit_replies_to_accounts_they_follow(): void
    {
        $author = User::factory()->create();
        $friend = User::factory()->create();
        $stranger = User::factory()->create();
        DB::table('follows')->insert(['follower_id' => $author->id, 'followed_id' => $friend->id]);

        $post = Post::factory()->create(['user_id' => $author->id, 'reply_policy' => 'following']);

        Sanctum::actingAs($stranger);
        $this->postJson('/api/v1/posts', ['body' => 'Hi', 'reply_to_id' => $post->id])->assertForbidden();
        $this->getJson("/api/v1/posts/{$post->id}")->assertJsonPath('data.can_reply', false);

        Sanctum::actingAs($friend);
        $this->postJson('/api/v1/posts', ['body' => 'Hi', 'reply_to_id' => $post->id])->assertCreated();
    }

    public function test_mentioned_only_posts_accept_replies_from_mentioned_accounts(): void
    {
        $author = User::factory()->create();
        $mentioned = User::factory()->create(['username' => 'Tariq_99']);
        $other = User::factory()->create();

        $post = Post::factory()->create([
            'user_id' => $author->id,
            'body' => 'What do you think, @tariq_99?',
            'reply_policy' => 'mentioned',
        ]);

        Sanctum::actingAs($other);
        $this->postJson('/api/v1/posts', ['body' => 'Me too', 'reply_to_id' => $post->id])->assertForbidden();

        Sanctum::actingAs($mentioned);
        $this->postJson('/api/v1/posts', ['body' => 'Looks fine', 'reply_to_id' => $post->id])->assertCreated();
    }

    public function test_only_the_author_can_delete_a_post(): void
    {
        $author = User::factory()->create(['posts_count' => 1]);
        $post = Post::factory()->create(['user_id' => $author->id]);

        Sanctum::actingAs(User::factory()->create());
        $this->deleteJson("/api/v1/posts/{$post->id}")->assertForbidden();

        Sanctum::actingAs($author);
        $this->deleteJson("/api/v1/posts/{$post->id}")->assertOk();

        $this->assertSoftDeleted($post);
        $this->assertSame(0, $author->fresh()->posts_count);
        $this->getJson("/api/v1/posts/{$post->id}")->assertNotFound();
    }

    public function test_likes_are_idempotent_and_counted(): void
    {
        $post = Post::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/posts/{$post->id}/like")->assertOk()->assertJsonPath('likes_count', 1);
        $this->postJson("/api/v1/posts/{$post->id}/like")->assertOk()->assertJsonPath('likes_count', 1);

        $this->getJson("/api/v1/posts/{$post->id}")->assertJsonPath('data.viewer_liked', true);

        $this->deleteJson("/api/v1/posts/{$post->id}/like")->assertOk()->assertJsonPath('likes_count', 0);
        $this->deleteJson("/api/v1/posts/{$post->id}/like")->assertOk()->assertJsonPath('likes_count', 0);
    }

    public function test_reposts_appear_in_the_feed_and_can_be_undone(): void
    {
        $post = Post::factory()->create(['body' => 'Original']);
        $viewer = User::factory()->create();
        Sanctum::actingAs($viewer);

        $this->postJson("/api/v1/posts/{$post->id}/repost")->assertOk()->assertJsonPath('reposts_count', 1);
        $this->postJson("/api/v1/posts/{$post->id}/repost")->assertOk()->assertJsonPath('reposts_count', 1);

        $this->getJson('/api/v1/feed')
            ->assertOk()
            ->assertJsonPath('data.0.repost_of.id', $post->id)
            ->assertJsonPath('data.0.repost_of.viewer_reposted', true)
            ->assertJsonPath('data.0.author.username', $viewer->username);

        $this->deleteJson("/api/v1/posts/{$post->id}/repost")->assertOk()->assertJsonPath('reposts_count', 0);
        $this->assertDatabaseCount('posts', 1);
    }
}
