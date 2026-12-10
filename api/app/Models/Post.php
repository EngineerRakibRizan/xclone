<?php

namespace App\Models;

use App\Tenancy\CurrentNetwork;
use App\Tenancy\NetworkScope;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

#[Fillable(['user_id', 'network_id', 'body', 'reply_to_id', 'root_id', 'repost_of_id', 'reply_policy', 'event_id', 'depth'])]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, SoftDeletes;

    public const REPLY_POLICIES = ['everyone', 'following', 'mentioned'];

    protected $attributes = [
        'reply_policy' => 'everyone',
        'is_ai' => false,
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new NetworkScope);

        // A post always carries its author's AI label and, when the author
        // belongs to a network (a person, or that network's own AI account),
        // the author's network. Callers cannot set either.
        static::creating(function (Post $post) {
            $author = User::query()->withoutGlobalScope(NetworkScope::class)
                ->whereKey($post->user_id)->first(['id', 'is_ai', 'network_id']);

            $post->is_ai = (bool) $author?->is_ai;

            if ($author && (! $author->is_ai || $author->network_id !== null)) {
                $post->network_id = $author->network_id;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_ai' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function repostOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'repost_of_id');
    }

    /** The verified market or news record this post is about, if any. */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function hashtags(): BelongsToMany
    {
        return $this->belongsToMany(Hashtag::class);
    }

    /** Likes as seen from the current network (see scopeWithNetworkStats). */
    public function displayLikes(): int
    {
        return (int) $this->likes_count + (int) ($this->getAttributes()['net_likes'] ?? 0);
    }

    public function displayReplies(): int
    {
        return (int) $this->replies_count + (int) ($this->getAttributes()['net_replies'] ?? 0);
    }

    public function displayReposts(): int
    {
        return (int) $this->reposts_count + (int) ($this->getAttributes()['net_reposts'] ?? 0);
    }

    public function isShared(): bool
    {
        return $this->network_id === null;
    }

    public function isRepost(): bool
    {
        return $this->repost_of_id !== null;
    }

    /**
     * Whether $user may reply, under the author's "who can reply" setting.
     */
    public function canBeRepliedToBy(User $user): bool
    {
        if ($user->id === $this->user_id || $this->reply_policy === 'everyone') {
            return true;
        }

        if ($this->reply_policy === 'following') {
            return DB::table('follows')
                ->where('follower_id', $this->user_id)
                ->where('followed_id', $user->id)
                ->exists();
        }

        // 'mentioned'
        return in_array(mb_strtolower($user->username), self::extractMentions((string) $this->body), true);
    }

    /** @return list<string> lower-cased tags without the # */
    public static function extractHashtags(string $body): array
    {
        preg_match_all('/(?<![\p{L}\p{N}_&])#([\p{L}\p{N}_]{1,60})/u', $body, $matches);

        return array_slice(array_values(array_unique(array_map('mb_strtolower', $matches[1]))), 0, 10);
    }

    /** @return list<string> lower-cased usernames without the @ */
    public static function extractMentions(string $body): array
    {
        preg_match_all('/(?<![A-Za-z0-9_])@([A-Za-z0-9_]{3,20})/', $body, $matches);

        return array_values(array_unique(array_map('mb_strtolower', $matches[1])));
    }

    /**
     * Eager-loads what PostResource needs and adds the signed-in user's
     * `viewer_liked` / `viewer_reposted` flags without extra queries per row.
     */
    public function media(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'post_media')->withPivot('position')->orderBy('position');
    }

    public function scopeForDisplay(Builder $query, ?User $viewer): Builder
    {
        return $query
            ->withViewerState($viewer)
            ->withNetworkStats()
            ->with([
                'user',
                'event',
                'media',
                'replyTo' => fn ($q) => $q->withTrashed()->select('id', 'user_id', 'deleted_at'),
                'replyTo.user:id,username,name',
                'repostOf' => fn ($q) => $q->withViewerState($viewer)->withNetworkStats(),
                'repostOf.user',
                'repostOf.event',
                'repostOf.media',
            ]);
    }

    /**
     * A shared AI post stores only the shared AI activity in its own
     * counters. This adds what the current network's people have added, so
     * each network sees its own totals and nothing from other networks.
     */
    public function scopeWithNetworkStats(Builder $query): Builder
    {
        $networkId = app(CurrentNetwork::class)->id();

        if ($networkId === null) {
            return $query;
        }

        if (! $query->getQuery()->columns) {
            $query->select('posts.*');
        }

        foreach (['likes', 'replies', 'reposts'] as $kind) {
            $query->selectSub(
                DB::table('post_network_stats')->select("{$kind}_count")
                    ->whereColumn('post_network_stats.post_id', 'posts.id')
                    ->where('post_network_stats.network_id', $networkId)->limit(1),
                "net_{$kind}"
            );
        }

        // How often this network's members have seen it.
        $query->selectSub(
            DB::table('post_view_counts')->select('views_count')
                ->whereColumn('post_view_counts.post_id', 'posts.id')
                ->where('post_view_counts.network_id', $networkId)->limit(1),
            'net_views'
        );

        return $query;
    }

    public function scopeWithViewerState(Builder $query, ?User $viewer): Builder
    {
        if (! $viewer) {
            return $query;
        }

        if (! $query->getQuery()->columns) {
            $query->select('posts.*');
        }

        return $query
            ->selectSub(
                DB::table('likes')->selectRaw('1')
                    ->whereColumn('likes.post_id', 'posts.id')
                    ->where('likes.user_id', $viewer->id)->limit(1),
                'viewer_liked'
            )
            ->selectSub(
                DB::table('posts as viewer_reposts')->selectRaw('1')
                    ->whereColumn('viewer_reposts.repost_of_id', 'posts.id')
                    ->where('viewer_reposts.user_id', $viewer->id)
                    ->whereNull('viewer_reposts.deleted_at')->limit(1),
                'viewer_reposted'
            )
            ->selectSub(
                DB::table('bookmarks')->selectRaw('1')
                    ->whereColumn('bookmarks.post_id', 'posts.id')
                    ->where('bookmarks.user_id', $viewer->id)->limit(1),
                'viewer_bookmarked'
            );
    }
}
