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
    public function like(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post) {
            $inserted = DB::table('likes')->insertOrIgnore([
                'user_id' => $user->id,
                'post_id' => $post->id,
                'created_at' => now(),
            ]);

            if ($inserted) {
                DB::table('posts')->where('id', $post->id)->increment('likes_count');
            }

            return (bool) $inserted;
        });
    }

    public function unlike(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post) {
            $deleted = DB::table('likes')->where('user_id', $user->id)->where('post_id', $post->id)->delete();

            if ($deleted) {
                DB::table('posts')->where('id', $post->id)
                    ->update(['likes_count' => DB::raw('GREATEST(likes_count - 1, 0)')]);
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

            Post::create(['user_id' => $user->id, 'repost_of_id' => $post->id]);
            DB::table('posts')->where('id', $post->id)->increment('reposts_count');

            return true;
        });
    }

    public function undoRepost(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post) {
            $deleted = Post::query()->where('user_id', $user->id)->where('repost_of_id', $post->id)->forceDelete();

            if ($deleted) {
                DB::table('posts')->where('id', $post->id)
                    ->update(['reposts_count' => DB::raw('GREATEST(reposts_count - 1, 0)')]);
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
                // AI followers are counted, but never as people.
                $counts = ['followers_count' => DB::raw('followers_count + 1')];
                if (! $follower->is_ai) {
                    $counts['human_followers_count'] = DB::raw('human_followers_count + 1');
                }
                DB::table('users')->where('id', $target->id)->update($counts);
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
                $counts = ['followers_count' => DB::raw('GREATEST(followers_count - 1, 0)')];
                if (! $follower->is_ai) {
                    $counts['human_followers_count'] = DB::raw('GREATEST(human_followers_count - 1, 0)');
                }
                DB::table('users')->where('id', $target->id)->update($counts);
                DB::table('users')->where('id', $follower->id)
                    ->update(['following_count' => DB::raw('GREATEST(following_count - 1, 0)')]);
            }

            return (bool) $deleted;
        });
    }
}
