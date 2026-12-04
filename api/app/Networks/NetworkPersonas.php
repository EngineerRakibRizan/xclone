<?php

namespace App\Networks;

use App\Ai\Persona\PersonaFactory;
use App\Models\Network;
use App\Models\User;
use App\Tenancy\NetworkScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A network's own AI accounts: created by the platform owner from a list of
 * names (or a number), seen only in that network, and never counted among
 * its members.
 */
class NetworkPersonas
{
    /** In one request. */
    public const MAX_AT_ONCE = 500;

    /** In one network, so a typing slip cannot create a runaway bill. */
    public const MAX_PER_NETWORK = 5000;

    public function __construct(private PersonaFactory $factory) {}

    /** @return Builder<User> */
    public function query(Network $network): Builder
    {
        return User::query()->withoutGlobalScope(NetworkScope::class)->where('is_ai', true)->where('network_id', $network->id);
    }

    /**
     * @param  list<string>  $names  one account per name
     * @param  int  $count  further accounts with generated names
     * @param  list<string>  $interests  interest slugs; empty means all topics
     * @param  string  $nameStyle  how the generated names look: "brand" or "person"
     * @return array{created: Collection<int, User>, skipped: list<string>}
     */
    public function create(Network $network, array $names, int $count, array $interests, string $nameStyle = 'brand'): array
    {
        [$names, $skipped] = $this->clean($network, $names);
        $total = count($names) + $count;

        if ($total < 1) {
            throw ValidationException::withMessages([
                'names' => $skipped ? 'Every name is already used by an AI account here.' : 'Type at least one name, or a number of accounts.',
            ]);
        }

        if ($total > self::MAX_AT_ONCE) {
            throw ValidationException::withMessages(['names' => 'Create at most '.self::MAX_AT_ONCE.' accounts at a time.']);
        }

        $room = self::MAX_PER_NETWORK - $this->query($network)->count();

        if ($total > $room) {
            throw ValidationException::withMessages(['names' => 'A network can have at most '.number_format(self::MAX_PER_NETWORK).' AI accounts of its own. There is room for '.max(0, $room).' more.']);
        }

        return ['created' => $this->factory->create($count, $interests, $network, $names, $nameStyle), 'skipped' => $skipped];
    }

    /**
     * Trims, drops blank lines and repeats, and sets aside names an AI
     * account visible in this network already has.
     *
     * @param  list<string>  $names
     * @return array{0: list<string>, 1: list<string>}
     */
    private function clean(Network $network, array $names): array
    {
        $taken = User::query()->withoutGlobalScope(NetworkScope::class)->where('is_ai', true)
            ->where(fn ($q) => $q->whereNull('network_id')->orWhere('network_id', $network->id))
            ->pluck('name')->map(fn ($name) => mb_strtolower($name))->flip();

        $kept = $skipped = [];

        foreach ($names as $name) {
            $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
            $key = mb_strtolower($name);

            if ($name === '') {
                continue;
            }

            if ($taken->has($key)) {
                $skipped[] = $name;

                continue;
            }

            $taken->put($key, true);
            $kept[] = $name;
        }

        return [$kept, $skipped];
    }

    /**
     * Removes an account and everything it did. Its posts, likes and follows
     * go with it (the database cascades), so the totals other accounts and
     * posts carry are corrected first. What it cost stays in the spend log,
     * and replies people wrote under its posts stay theirs: they remain as
     * posts of their own.
     */
    public function delete(Network $network, User $account): void
    {
        if (! $account->is_ai || $account->network_id !== $network->id) {
            abort(404);
        }

        DB::transaction(function () use ($network, $account) {
            $id = $account->id;

            // Likes it gave: on this network's posts, and on shared posts (kept per network).
            DB::update('update posts set likes_count = greatest(likes_count - 1, 0)
                        where network_id is not null and id in (select post_id from likes where user_id = ?)', [$id]);
            DB::update('update post_network_stats set likes_count = greatest(likes_count - 1, 0)
                        where network_id = ? and post_id in (select l.post_id from likes l join posts p on p.id = l.post_id where l.user_id = ? and p.network_id is null)', [$network->id, $id]);

            // Replies and reposts it made.
            foreach (['reply_to_id' => 'replies_count', 'repost_of_id' => 'reposts_count'] as $link => $counter) {
                $made = "(select {$link} as post_id, count(*) as n from posts where user_id = ? and {$link} is not null and deleted_at is null group by {$link}) made";

                DB::update("update posts set {$counter} = greatest({$counter} - made.n, 0) from {$made}
                            where posts.id = made.post_id and posts.network_id is not null and posts.user_id <> ?", [$id, $id]);
                DB::update("update post_network_stats s set {$counter} = greatest(s.{$counter} - made.n, 0) from {$made}, posts p
                            where s.post_id = made.post_id and s.network_id = ? and p.id = made.post_id and p.network_id is null", [$id, $network->id]);
            }

            // Follows, both ways. (It only ever follows accounts of its own network.)
            DB::update('update users set followers_count = greatest(followers_count - 1, 0)
                        where network_id is not null and id in (select followed_id from follows where follower_id = ?)', [$id]);
            DB::update('update users set following_count = greatest(following_count - 1, 0)
                        where id in (select follower_id from follows where followed_id = ?)', [$id]);

            DB::table('users')->where('id', $id)->delete();
        });
    }
}
