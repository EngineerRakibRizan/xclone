<?php

namespace App\Social;

use App\Models\Event;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The one way a post gets created or deleted. People (through the API) and
 * AI accounts (through the engine) both go through here, so hashtags,
 * counters, reply threading, the AI label and network ownership behave
 * identically for both.
 *
 * Which network a post belongs to:
 *   - written by a person: that person's network
 *   - written by a network's own AI account: that network
 *   - written by a shared AI account in reply to a network's post: that network
 *   - anything else a shared AI account writes: shared (no network)
 */
class PostPublisher
{
    public function __construct(private NetworkCounters $counters) {}

    /**
     * @param  list<\App\Models\Media>  $media  pictures or a video to show with the post
     */
    public function publish(User $author, string $body, ?Post $parent = null, string $replyPolicy = 'everyone', ?Event $event = null, array $media = []): Post
    {
        return DB::transaction(function () use ($author, $body, $parent, $replyPolicy, $event, $media) {
            $post = Post::create([
                'user_id' => $author->id,
                'network_id' => $author->network_id ?? $parent?->network_id,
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

            // Up to four pictures, or a single video.
            $media = array_slice($media, 0, 4);
            if ($media) {
                $post->media()->attach(collect($media)->values()->mapWithKeys(fn ($m, $i) => [
                    $m->id => ['network_id' => $post->network_id, 'position' => $i],
                ])->all());
            }

            $this->counters->bumpPosts($author, $post->network_id, 1);

            if ($parent) {
                $this->counters->bumpPost($parent, 'replies_count', 1, $post->network_id);
            }

            return $post;
        });
    }

    public function delete(Post $post): void
    {
        DB::transaction(function () use ($post) {
            // Reposts of a deleted post go with it.
            Post::query()->where('repost_of_id', $post->id)->forceDelete();

            if ($post->reply_to_id && ($parent = Post::query()->find($post->reply_to_id))) {
                $this->counters->bumpPost($parent, 'replies_count', -1, $post->network_id);
            }

            if ($author = User::query()->find($post->user_id)) {
                $this->counters->bumpPosts($author, $post->network_id, -1);
            }

            $post->delete();
        });
    }
}
