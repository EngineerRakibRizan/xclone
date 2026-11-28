<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

#[Fillable(['user_id', 'body', 'reply_to_id', 'root_id', 'repost_of_id', 'reply_policy', 'event_id', 'depth'])]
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
        // A post always carries its author's AI label. Callers cannot set it.
        static::creating(function (Post $post) {
            $post->is_ai = (bool) User::query()->whereKey($post->user_id)->value('is_ai');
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
    public function scopeForDisplay(Builder $query, ?User $viewer): Builder
    {
        return $query
            ->withViewerState($viewer)
            ->with([
                'user',
                'event',
                'replyTo' => fn ($q) => $q->withTrashed()->select('id', 'user_id', 'deleted_at'),
                'replyTo.user:id,username,name',
                'repostOf' => fn ($q) => $q->withViewerState($viewer),
                'repostOf.user',
                'repostOf.event',
            ]);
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
            );
    }
}
