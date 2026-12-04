<?php

namespace App\Social;

use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Keeps like, reply, repost and follower counts in the right place.
 *
 * A shared AI post or account is visible in every network, so its own
 * counters hold only shared AI activity. What one network's people add is
 * kept in a per-network row. That way each network sees "AI activity + our
 * own people" and never a number that includes another network's users.
 */
class NetworkCounters
{
    private const POST_COLUMNS = ['likes_count', 'replies_count', 'reposts_count'];

    /**
     * @param  int|null  $actorNetworkId  network of whoever caused the change (null for an AI account)
     */
    public function bumpPost(Post $post, string $column, int $delta, ?int $actorNetworkId): void
    {
        if (! in_array($column, self::POST_COLUMNS, true)) {
            throw new InvalidArgumentException("Unknown post counter [{$column}].");
        }

        if ($post->network_id === null && $actorNetworkId !== null) {
            DB::statement(
                "insert into post_network_stats (post_id, network_id, {$column}) values (?, ?, GREATEST(?, 0))
                 on conflict (post_id, network_id) do update set {$column} = GREATEST(post_network_stats.{$column} + ?, 0)",
                [$post->id, $actorNetworkId, $delta, $delta]
            );

            return;
        }

        DB::table('posts')->where('id', $post->id)
            ->update([$column => DB::raw("GREATEST({$column} + ".(int) $delta.', 0)')]);
    }

    /**
     * An account's post total. What a shared AI account writes inside one
     * network (a reply to a member) is counted for that network only, so its
     * profile never shows more posts than the network can see.
     */
    public function bumpPosts(User $author, ?int $postNetworkId, int $delta): void
    {
        if ($author->network_id === null && $postNetworkId !== null) {
            DB::statement(
                'insert into user_network_stats (user_id, network_id, posts_count) values (?, ?, GREATEST(?, 0))
                 on conflict (user_id, network_id) do update set posts_count = GREATEST(user_network_stats.posts_count + ?, 0)',
                [$author->id, $postNetworkId, $delta, $delta]
            );

            return;
        }

        DB::table('users')->where('id', $author->id)
            ->update(['posts_count' => DB::raw('GREATEST(posts_count + '.(int) $delta.', 0)')]);
    }

    public function bumpFollowers(User $target, User $follower, int $delta): void
    {
        // The per-network rows hold people only. A network's own AI account
        // following a shared account is left out, so it can never be shown
        // as a person and never shows up in another network's numbers.
        if ($target->network_id === null && $follower->network_id !== null && $follower->is_ai) {
            return;
        }

        // A person following a shared AI account: counted for their network only.
        if ($target->network_id === null && $follower->network_id !== null) {
            DB::statement(
                'insert into user_network_stats (user_id, network_id, followers_count) values (?, ?, GREATEST(?, 0))
                 on conflict (user_id, network_id) do update set followers_count = GREATEST(user_network_stats.followers_count + ?, 0)',
                [$target->id, $follower->network_id, $delta, $delta]
            );

            return;
        }

        $counts = ['followers_count' => DB::raw('GREATEST(followers_count + '.(int) $delta.', 0)')];

        // AI followers are counted, but never as people.
        if (! $follower->is_ai) {
            $counts['human_followers_count'] = DB::raw('GREATEST(human_followers_count + '.(int) $delta.', 0)');
        }

        DB::table('users')->where('id', $target->id)->update($counts);
    }
}
