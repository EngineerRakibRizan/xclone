<?php

namespace App\Networks;

use App\Models\Network;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Moves or copies accounts and what they posted from one network to another.
 *
 * Moving takes the accounts out of the first network: members or automated
 * profiles, with their posts, likes and follows. Anything that would be left
 * pointing across the two networks (a reply under a post that moved away, a
 * follow of someone who stayed) is cut, because one network never sees into
 * another.
 *
 * Copying leaves the first network as it is and gives the second its own
 * set of the same automated profiles and posts, so a new network does not
 * start empty. Only automated profiles are copied: a member's account is
 * theirs and exists once.
 *
 * Afterwards every total is counted again from the rows that exist.
 */
class NetworkTransfer
{
    public const WHAT = ['ai_accounts', 'members', 'both'];

    public function __construct(private NetworkWiper $wiper) {}

    /**
     * @return array{profiles: int, members: int, posts: int, skipped: int}
     */
    public function move(Network $from, Network $to, string $what): array
    {
        $this->check($from, $to);

        return DB::transaction(function () use ($from, $to, $what) {
            $kind = match ($what) {
                'ai_accounts' => 'u.is_ai',
                // A network's administrators and operators stay with it.
                // The business's own account stays too: it is the network's, not a member.
                'members' => "(not u.is_ai and u.role = 'user' and not u.is_official and not u.is_hidden)",
                'both' => "(u.is_ai or (u.role = 'user' and not u.is_official and not u.is_hidden))",
                default => throw new InvalidArgumentException("Unknown choice [{$what}]."),
            };

            $candidates = (int) DB::selectOne("select count(*) as n from users u where u.network_id = ? and {$kind}", [$from->id])->n;

            // An account whose username or email is already taken in the other network stays where it is.
            DB::statement('drop table if exists pg_temp.moving_users');
            DB::statement('create temp table moving_users (id bigint primary key) on commit drop');
            DB::statement("insert into moving_users
                select u.id from users u
                 where u.network_id = ? and {$kind}
                   and not exists (select 1 from users t where t.network_id = ? and lower(t.username) = lower(u.username))
                   and (u.email is null or not exists (select 1 from users t where t.network_id = ? and t.email = u.email))", [$from->id, $to->id, $to->id]);

            DB::statement('drop table if exists pg_temp.moving_posts');
            DB::statement('create temp table moving_posts (id bigint primary key) on commit drop');
            DB::statement('insert into moving_posts select p.id from posts p join moving_users m on m.id = p.user_id');

            $users = 'select id from moving_users';
            $posts = 'select id from moving_posts';
            $staying = "select id from users where network_id = {$from->id} and id not in ({$users})";

            // Replies left behind under a post that is moving become posts of their own, and the other way round.
            DB::statement("update posts set reply_to_id = null, root_id = null, depth = 0 where network_id = ? and id not in ({$posts}) and reply_to_id in ({$posts})", [$from->id]);
            DB::statement("update posts set root_id = null where network_id = ? and id not in ({$posts}) and root_id in ({$posts})", [$from->id]);
            DB::statement("update posts p set reply_to_id = null, root_id = null, depth = 0 from posts parent
                where p.id in ({$posts}) and parent.id = p.reply_to_id and parent.network_id = ? and parent.id not in ({$posts})", [$from->id]);
            DB::statement("update posts p set root_id = null from posts root
                where p.id in ({$posts}) and root.id = p.root_id and root.network_id = ? and root.id not in ({$posts})", [$from->id]);

            // Reposts, likes and follows that would cross between the two networks.
            DB::statement("delete from posts where repost_of_id in ({$posts}) and id not in ({$posts})");
            DB::statement("delete from posts p using posts target
                where p.id in ({$posts}) and target.id = p.repost_of_id and target.network_id = ? and target.id not in ({$posts})", [$from->id]);
            DB::statement("delete from likes where post_id in ({$posts}) and user_id in ({$staying})");
            DB::statement("delete from likes l using posts p where l.user_id in ({$users}) and p.id = l.post_id and p.network_id = ? and p.id not in ({$posts})", [$from->id]);
            DB::statement("delete from bookmarks where post_id in ({$posts}) and user_id in ({$staying})");
            DB::statement("delete from bookmarks b using posts p where b.user_id in ({$users}) and p.id = b.post_id and p.network_id = ? and p.id not in ({$posts})", [$from->id]);
            DB::statement("delete from follows where (follower_id in ({$users}) and followed_id in ({$staying})) or (followed_id in ({$users}) and follower_id in ({$staying}))");

            // Private conversations with someone who stays cannot follow; the rest move along.
            DB::statement("delete from conversations where (user_one_id in ({$users}) and user_two_id in ({$staying})) or (user_two_id in ({$users}) and user_one_id in ({$staying}))");
            DB::statement("update conversations set network_id = ?, assigned_to = null where network_id = ? and (user_one_id in ({$users}) or user_two_id in ({$users}))", [$to->id, $from->id]);
            foreach (['messages', 'conversation_notes'] as $table) {
                DB::statement("update {$table} set network_id = ? where network_id = ? and conversation_id in (select id from conversations where network_id = ?)", [$to->id, $from->id, $to->id]);
            }

            $moved = [
                'profiles' => (int) DB::selectOne("select count(*) as n from users where is_ai and id in ({$users})")->n,
                'members' => (int) DB::selectOne("select count(*) as n from users where not is_ai and id in ({$users})")->n,
                'posts' => (int) DB::selectOne("select count(*) as n from posts where id in ({$posts}) and repost_of_id is null and deleted_at is null")->n,
            ];

            DB::statement("update posts set network_id = ? where id in ({$posts})", [$to->id]);
            DB::statement("update post_media set network_id = ? where post_id in ({$posts})", [$to->id]);
            // What the old network's members saw of these posts stays behind with them.
            DB::statement("delete from post_view_counts where post_id in ({$posts})");
            DB::statement("update ai_actions set network_id = ? where network_id = ? and user_id in ({$users})", [$to->id, $from->id]);
            DB::statement("update users set network_id = ? where id in ({$users})", [$to->id]);

            // Members sign in again at their new network's address.
            DB::statement("delete from personal_access_tokens where tokenable_type = ? and tokenable_id in ({$users})", [User::class]);

            $this->wiper->recount();

            return [...$moved, 'skipped' => $candidates - $moved['profiles'] - $moved['members']];
        });
    }

    /**
     * Gives the second network its own copies of the first network's
     * automated profiles and what they posted.
     *
     * @return array{profiles: int, members: int, posts: int, skipped: int}
     */
    public function copy(Network $from, Network $to): array
    {
        $this->check($from, $to);

        return DB::transaction(function () use ($from, $to) {
            $candidates = (int) DB::selectOne('select count(*) as n from users where network_id = ? and is_ai', [$from->id])->n;

            // Old id beside the new one, so everything that points at an account or a post can be pointed at its copy.
            DB::statement('drop table if exists pg_temp.copy_users');
            DB::statement('create temp table copy_users (old bigint primary key, new bigint not null) on commit drop');
            DB::statement("insert into copy_users
                select u.id, nextval(pg_get_serial_sequence('users', 'id')) from users u
                 where u.network_id = ? and u.is_ai
                   and not exists (select 1 from users t where t.network_id = ? and lower(t.username) = lower(u.username))", [$from->id, $to->id]);

            DB::statement('insert into users ('.$this->columns('users').') select '.$this->columns('users', [
                'id' => 'c.new',
                'network_id' => (string) $to->id,
                'email' => 'null', 'password' => 'null', 'remember_token' => 'null', 'email_verified_at' => 'null',
                'followers_count' => '0', 'human_followers_count' => '0', 'following_count' => '0', 'posts_count' => '0',
                // Spread their first actions out, so the copies do not all post in the same minute.
                'ai_next_action_at' => "now() + random() * interval '45 minutes'",
            ], 'u').' from users u join copy_users c on c.old = u.id');

            DB::statement('insert into interest_user (interest_id, user_id) select i.interest_id, c.new from interest_user i join copy_users c on c.old = i.user_id');

            // Their own posts and replies first, then their reposts of anything that will exist in the new network.
            DB::statement('drop table if exists pg_temp.copy_posts');
            DB::statement('create temp table copy_posts (old bigint primary key, new bigint not null) on commit drop');
            DB::statement("insert into copy_posts
                select p.id, nextval(pg_get_serial_sequence('posts', 'id')) from posts p join copy_users c on c.old = p.user_id
                 where p.network_id = ? and p.deleted_at is null and p.repost_of_id is null order by p.id", [$from->id]);
            DB::statement("insert into copy_posts
                select p.id, nextval(pg_get_serial_sequence('posts', 'id')) from posts p join copy_users c on c.old = p.user_id
                  join posts target on target.id = p.repost_of_id
                 where p.network_id = ? and p.deleted_at is null
                   and (target.network_id is null or target.id in (select old from copy_posts)) order by p.id", [$from->id]);

            // A link to a shared post is kept as it is, a link to a copied post points at the copy, and any other link is dropped.
            $link = fn (string $column, string $alias) => "case when {$alias}_copy.new is not null then {$alias}_copy.new when {$alias}.network_id is null then p.{$column} else null end";

            DB::statement('insert into posts ('.$this->columns('posts').') select '.$this->columns('posts', [
                'id' => 'cp.new',
                'user_id' => 'cu.new',
                'network_id' => (string) $to->id,
                'reply_to_id' => $link('reply_to_id', 'parent'),
                'root_id' => $link('root_id', 'root'),
                'repost_of_id' => $link('repost_of_id', 'target'),
                'depth' => 'case when p.reply_to_id is null or parent_copy.new is not null or parent.network_id is null then p.depth else 0 end',
                'likes_count' => '0', 'replies_count' => '0', 'reposts_count' => '0',
            ], 'p').' from posts p
                join copy_posts cp on cp.old = p.id
                join copy_users cu on cu.old = p.user_id
                left join posts parent on parent.id = p.reply_to_id left join copy_posts parent_copy on parent_copy.old = p.reply_to_id
                left join posts root on root.id = p.root_id left join copy_posts root_copy on root_copy.old = p.root_id
                left join posts target on target.id = p.repost_of_id left join copy_posts target_copy on target_copy.old = p.repost_of_id');

            DB::statement('insert into hashtag_post (hashtag_id, post_id) select h.hashtag_id, cp.new from hashtag_post h join copy_posts cp on cp.old = h.post_id');
            DB::statement('insert into post_media (post_id, media_id, network_id, position) select cp.new, m.media_id, ?, m.position from post_media m join copy_posts cp on cp.old = m.post_id', [$to->id]);

            // Likes and follows among the copied profiles, and theirs of shared posts and shared profiles.
            DB::statement('insert into likes (user_id, post_id, created_at)
                select cu.new, coalesce(cp.new, l.post_id), l.created_at from likes l
                  join copy_users cu on cu.old = l.user_id join posts p on p.id = l.post_id left join copy_posts cp on cp.old = l.post_id
                 where cp.new is not null or p.network_id is null');
            DB::statement('insert into follows (follower_id, followed_id, created_at)
                select cu.new, coalesce(cf.new, f.followed_id), f.created_at from follows f
                  join copy_users cu on cu.old = f.follower_id join users u on u.id = f.followed_id left join copy_users cf on cf.old = f.followed_id
                 where cf.new is not null or u.network_id is null');

            $copied = (int) DB::selectOne('select count(*) as n from copy_users')->n;
            $posts = (int) DB::selectOne('select count(*) as n from copy_posts cp join posts p on p.id = cp.old where p.repost_of_id is null')->n;

            $this->wiper->recount();

            return ['profiles' => $copied, 'members' => 0, 'posts' => $posts, 'skipped' => $candidates - $copied];
        });
    }

    private function check(Network $from, Network $to): void
    {
        if ($from->id === $to->id) {
            throw new InvalidArgumentException('Choose a different network to transfer to.');
        }
    }

    /**
     * A table's columns as a list for INSERT, or, with $from, as the matching
     * SELECT list in which some columns are replaced by other expressions.
     *
     * @param  array<string, string>  $replace
     */
    private function columns(string $table, array $replace = [], ?string $from = null): string
    {
        return collect(Schema::getColumnListing($table))
            ->map(fn (string $column) => $from === null ? '"'.$column.'"' : ($replace[$column] ?? $from.'."'.$column.'"'))
            ->implode(', ');
    }
}
