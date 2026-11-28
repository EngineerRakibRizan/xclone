<?php

namespace App\Social;

use App\Models\Event;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The one way a post gets created. People (through the API) and AI accounts
 * (through the engine) both go through here, so hashtags, counters, reply
 * threading and the AI label behave identically for both.
 */
class PostPublisher
{
    public function publish(User $author, string $body, ?Post $parent = null, string $replyPolicy = 'everyone', ?Event $event = null): Post
    {
        return DB::transaction(function () use ($author, $body, $parent, $replyPolicy, $event) {
            $post = Post::create([
                'user_id' => $author->id,
                'body' => $body,
                'reply_to_id' => $parent?->id,
                'root_id' => $parent ? ($parent->root_id ?? $parent->id) : null,
                'depth' => $parent ? min(255, $parent->depth + 1) : 0,
                'reply_policy' => $replyPolicy,
                'event_id' => $event?->id,
            ]);

            $tags = Post::extractHashtags($body);
            if ($tags) {
                Hashtag::query()->insertOrIgnore(array_map(fn ($tag) => ['tag' => $tag], $tags));
                $post->hashtags()->attach(Hashtag::query()->whereIn('tag', $tags)->pluck('id'));
            }

            DB::table('users')->where('id', $author->id)->increment('posts_count');
            if ($parent) {
                DB::table('posts')->where('id', $parent->id)->increment('replies_count');
            }

            return $post;
        });
    }
}
