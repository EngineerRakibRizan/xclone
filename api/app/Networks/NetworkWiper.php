<?php

namespace App\Networks;

use App\Models\Network;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Bulk deletion from the dashboard: every post, every automated profile or
 * every member of one network, or the shared pool's posts and profiles.
 *
 * Rows are removed outright (the database cascades likes, follows, replies'
 * links and so on), and then every like, reply, repost, follower and post
 * total is counted again from what is left, so no profile or post is left
 * showing a number that points at something deleted.
 */
class NetworkWiper
{
    public const NETWORK = ['posts', 'ai_accounts', 'members', 'everything'];

    public const SHARED = ['posts', 'profiles'];

    /**
     * @return array{posts: int, ai_accounts: int, members: int}
     */
    public function network(Network $network, string $what): array
    {
        $deleted = ['posts' => 0, 'ai_accounts' => 0, 'members' => 0];
        $files = [];

        DB::transaction(function () use ($network, $what, &$deleted, &$files) {
            $accounts = fn () => DB::table('users')->where('network_id', $network->id);

            if (in_array($what, ['posts', 'everything'], true)) {
                $deleted['posts'] = DB::table('posts')->where('network_id', $network->id)->delete();
            }

            if (in_array($what, ['ai_accounts', 'everything'], true)) {
                $files = [...$files, ...$this->ownFiles($accounts()->where('is_ai', true))];
                $deleted['ai_accounts'] = $accounts()->where('is_ai', true)->delete();
            }

            if (in_array($what, ['members', 'everything'], true)) {
                // The network's administrators and operators keep their sign-in.
                $members = fn () => $accounts()->where('is_ai', false)->where('role', 'user')->where('is_official', false)->where('is_hidden', false);
                $files = [...$files, ...$this->ownFiles($members())];
                $deleted['members'] = $members()->delete();
            }

            $this->recount();
        });

        Storage::disk('public')->delete($this->unused($files));

        return $deleted;
    }

    /** Of these pictures, the ones no remaining account still shows (a copied profile shares its original's). */
    private function unused(array $files): array
    {
        if ($files === []) {
            return [];
        }

        $inUse = DB::table('users')->whereIn('avatar_path', $files)->pluck('avatar_path')
            ->merge(DB::table('users')->whereIn('cover_path', $files)->pluck('cover_path'))->all();

        return array_values(array_diff($files, $inUse));
    }

    /**
     * @return array{posts: int, profiles: int}
     */
    public function shared(string $what): array
    {
        $deleted = ['posts' => 0, 'profiles' => 0];
        $files = [];

        DB::transaction(function () use ($what, &$deleted, &$files) {
            if ($what === 'posts') {
                // Everything the shared profiles wrote, wherever it was written.
                $deleted['posts'] = DB::table('posts')->whereIn('user_id', fn ($q) => $q->select('id')->from('users')->where('is_ai', true)->whereNull('network_id'))->delete();
            }

            if ($what === 'profiles') {
                $pool = fn () => DB::table('users')->where('is_ai', true)->whereNull('network_id');
                $files = $this->ownFiles($pool());
                $deleted['profiles'] = $pool()->delete();
            }

            $this->recount();
        });

        Storage::disk('public')->delete($this->unused($files));

        return $deleted;
    }

    /** Pictures that belong to these accounts alone (library pictures are shared and stay). */
    private function ownFiles($accounts): array
    {
        return $accounts->get(['avatar_path', 'cover_path'])
            ->flatMap(fn ($row) => [$row->avatar_path, $row->cover_path])
            ->filter(fn ($path) => $path && ! str_starts_with($path, 'avatars/library/'))
            ->values()->all();
    }

    /**
     * Counts everything again from the rows that exist. The rules are the
     * ones App\Social\NetworkCounters applies one action at a time:
     *  - a network's post or account carries its own totals;
     *  - a shared post or account carries only what shared accounts did,
     *    and what each network's people added sits in a row per network.
     */
    public function recount(): void
    {
        $live = 'deleted_at is null';

        // Posts that belong to a network: everything counts.
        DB::statement("update posts p set
            likes_count = (select count(*) from likes l where l.post_id = p.id),
            replies_count = (select count(*) from posts c where c.reply_to_id = p.id and c.{$live}),
            reposts_count = (select count(*) from posts r where r.repost_of_id = p.id and r.{$live})
            where p.network_id is not null");

        // Shared posts: only what shared accounts did.
        DB::statement("update posts p set
            likes_count = (select count(*) from likes l join users u on u.id = l.user_id where l.post_id = p.id and u.network_id is null),
            replies_count = (select count(*) from posts c where c.reply_to_id = p.id and c.network_id is null and c.{$live}),
            reposts_count = (select count(*) from posts r join users u on u.id = r.user_id where r.repost_of_id = p.id and u.network_id is null and r.{$live})
            where p.network_id is null");

        // What each network's accounts added to shared posts.
        DB::table('post_network_stats')->delete();
        DB::statement("insert into post_network_stats (post_id, network_id, likes_count, replies_count, reposts_count)
            select post_id, network_id, sum(likes), sum(replies), sum(reposts) from (
                select l.post_id, u.network_id, 1 as likes, 0 as replies, 0 as reposts
                  from likes l join users u on u.id = l.user_id join posts p on p.id = l.post_id
                 where p.network_id is null and u.network_id is not null
                union all
                select c.reply_to_id, c.network_id, 0, 1, 0
                  from posts c join posts p on p.id = c.reply_to_id
                 where p.network_id is null and c.network_id is not null and c.{$live}
                union all
                select r.repost_of_id, u.network_id, 0, 0, 1
                  from posts r join users u on u.id = r.user_id join posts p on p.id = r.repost_of_id
                 where p.network_id is null and u.network_id is not null and r.{$live}
            ) added group by post_id, network_id");

        // Accounts that belong to a network. Reposts are not counted as posts.
        DB::statement("update users u set
            posts_count = (select count(*) from posts p where p.user_id = u.id and p.repost_of_id is null and p.{$live}),
            followers_count = (select count(*) from follows f where f.followed_id = u.id),
            human_followers_count = (select count(*) from follows f join users x on x.id = f.follower_id where f.followed_id = u.id and not x.is_ai),
            following_count = (select count(*) from follows f where f.follower_id = u.id)
            where u.network_id is not null");

        // Shared accounts: their shared posts, and followers that are shared themselves.
        DB::statement("update users u set
            posts_count = (select count(*) from posts p where p.user_id = u.id and p.network_id is null and p.repost_of_id is null and p.{$live}),
            followers_count = (select count(*) from follows f join users x on x.id = f.follower_id where f.followed_id = u.id and x.network_id is null),
            human_followers_count = (select count(*) from follows f join users x on x.id = f.follower_id where f.followed_id = u.id and x.network_id is null and not x.is_ai),
            following_count = (select count(*) from follows f where f.follower_id = u.id)
            where u.network_id is null");

        // What each network sees of a shared account: its posts there, and its people who follow it.
        DB::table('user_network_stats')->delete();
        DB::statement("insert into user_network_stats (user_id, network_id, posts_count, followers_count)
            select user_id, network_id, sum(posts), sum(followers) from (
                select p.user_id, p.network_id, 1 as posts, 0 as followers
                  from posts p join users u on u.id = p.user_id
                 where u.network_id is null and p.network_id is not null and p.repost_of_id is null and p.{$live}
                union all
                select f.followed_id, x.network_id, 0, 1
                  from follows f join users x on x.id = f.follower_id join users u on u.id = f.followed_id
                 where u.network_id is null and x.network_id is not null and not x.is_ai
            ) seen group by user_id, network_id");
    }
}
