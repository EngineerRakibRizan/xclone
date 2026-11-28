<?php

namespace App\Social;

use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Likes, reposts and follows. Shared by the API controllers and the AI
 * engine. Every method is safe to call twice: counters only move when
 * something actually changed.
 */
class Engagement
{
    public function __construct(private NetworkCounters $counters) {}

    public function like(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post) {
            $inserted = DB::table('likes')->insertOrIgnore([
                'user_id' => $user->id,
                'post_id' => $post->id,
                'created_at' => now(),
            ]);

            if ($inserted) {
                $this->counters->bumpPost($post, 'likes_count', 1, $user->network_id);
            }

            return (bool) $inserted;
        });
    }

    public function unlike(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post) {
            $deleted = DB::table('likes')->where('user_id', $user->id)->where('post_id', $post->id)->delete();

            if ($deleted) {
                $this->counters->bumpPost($post, 'likes_count', -1, $user->network_id);
            }

            return (bool) $deleted;
        });
    }

    public function repost(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post) {
            $exists = Post::query()->where('user_id', $user->id)->where('repost_of_id', $post->id)->exists();

            if ($exists) {
                return false;
            }

            Post::create([
                'user_id' => $user->id,
                'repost_of_id' => $post->id,
                // An AI account reposting one network's post: the repost
                // belongs to that network, so it is never shown elsewhere.
                'network_id' => $user->network_id ?? $post->network_id,
            ]);

            $this->counters->bumpPost($post, 'reposts_count', 1, $user->network_id);

            return true;
        });
    }

    public function undoRepost(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post) {
            $deleted = Post::query()->where('user_id', $user->id)->where('repost_of_id', $post->id)->forceDelete();

            if ($deleted) {
                $this->counters->bumpPost($post, 'reposts_count', -1, $user->network_id);
            }

            return (bool) $deleted;
        });
    }

    public function follow(User $follower, User $target): bool
    {
        if ($follower->id === $target->id) {
            return false;
        }

        return DB::transaction(function () use ($follower, $target) {
            $inserted = DB::table('follows')->insertOrIgnore([
                'follower_id' => $follower->id,
                'followed_id' => $target->id,
                'created_at' => now(),
            ]);

            if ($inserted) {
                $this->counters->bumpFollowers($target, $follower, 1);
                DB::table('users')->where('id', $follower->id)->increment('following_count');
            }

            return (bool) $inserted;
        });
    }

    public function unfollow(User $follower, User $target): bool
    {
        return DB::transaction(function () use ($follower, $target) {
            $deleted = DB::table('follows')
                ->where('follower_id', $follower->id)
                ->where('followed_id', $target->id)
                ->delete();

            if ($deleted) {
                $this->counters->bumpFollowers($target, $follower, -1);
                DB::table('users')->where('id', $follower->id)
                    ->update(['following_count' => DB::raw('GREATEST(following_count - 1, 0)')]);
            }

            return (bool) $deleted;
        });
    }
}
