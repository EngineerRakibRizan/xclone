<?php

namespace App\Models;

use App\Tenancy\CurrentNetwork;
use App\Tenancy\NetworkScope;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use LogicException;

/**
 * `is_ai` is deliberately not fillable. It is set through User::createAi()
 * (or the factory's ai() state) and can never be changed on an existing
 * account, so no endpoint or admin screen can remove the AI label.
 *
 * `network_id` is not fillable either. A person belongs to exactly one
 * network, set when they register. An AI account either has no network (it
 * is shared and appears in every network) or was created for one network
 * and is seen only there. Neither kind can be moved afterwards.
 */
#[Fillable(['name', 'username', 'email', 'password', 'birthdate', 'bio', 'location', 'website', 'language'])]
#[Hidden(['password', 'remember_token', 'email', 'birthdate', 'ai_profile'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $attributes = [
        'is_ai' => false,
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new NetworkScope);

        static::updating(function (User $user) {
            if ($user->isDirty('is_ai')) {
                throw new LogicException('The AI label of an account cannot be changed.');
            }

            if ($user->isDirty('network_id')) {
                throw new LogicException('An account cannot be moved to another network.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'onboarded_at' => 'datetime',
            'suspended_at' => 'datetime',
            'birthdate' => 'date',
            'password' => 'hashed',
            'is_ai' => 'boolean',
            'is_official' => 'boolean',
            'is_hidden' => 'boolean',
            'staff_seen_at' => 'datetime',
            'ai_profile' => 'array',
        ];
    }

    /**
     * Create a labelled AI account. AI accounts have no email or password,
     * so nobody can sign in as one.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function createAi(array $attributes, ?Network $network = null): self
    {
        $user = new self;
        $user->fill(collect($attributes)->except(['email', 'password', 'ai_profile'])->all());
        $user->is_ai = true;
        // Null: shared with every network. Set: seen only in that network.
        $user->network_id = $network?->id;
        $user->ai_profile = $attributes['ai_profile'] ?? null;
        $user->onboarded_at = now();
        $user->save();

        return $user;
    }

    public static function findByUsername(string $username): ?self
    {
        return static::query()
            ->whereRaw('lower(username) = ?', [mb_strtolower($username)])
            ->first();
    }

    public function network(): BelongsTo
    {
        return $this->belongsTo(Network::class);
    }

    /**
     * Followers as seen from the current network: for a shared AI account
     * that is its AI followers plus this network's people. Needs
     * withNetworkStats() on the query; without it, only the stored count.
     */
    public function displayFollowers(): int
    {
        return (int) $this->followers_count + (int) ($this->getAttributes()['net_followers'] ?? 0);
    }

    /** Posts as seen from the current network (see displayFollowers). */
    public function displayPosts(): int
    {
        return (int) $this->posts_count + (int) ($this->getAttributes()['net_posts'] ?? 0);
    }

    /** Every follower counted in user_network_stats is a person. */
    public function displayHumanFollowers(): int
    {
        return (int) $this->human_followers_count + (int) ($this->getAttributes()['net_followers'] ?? 0);
    }

    /** Adds this network's own follower count for shared AI accounts. */
    public function scopeWithNetworkStats(Builder $query): Builder
    {
        $networkId = app(CurrentNetwork::class)->id();

        if ($networkId === null) {
            return $query;
        }

        if (! $query->getQuery()->columns) {
            $query->select('users.*');
        }

        foreach (['followers', 'posts'] as $kind) {
            $query->selectSub(
                DB::table('user_network_stats')->select("{$kind}_count")
                    ->whereColumn('user_network_stats.user_id', 'users.id')
                    ->where('user_network_stats.network_id', $networkId)->limit(1),
                "net_{$kind}"
            );
        }

        return $query;
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Interest::class);
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'follows', 'follower_id', 'followed_id');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'follows', 'followed_id', 'follower_id');
    }

    public function likedPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'likes');
    }

    public function isFollowing(User $other): bool
    {
        return DB::table('follows')
            ->where('follower_id', $this->id)
            ->where('followed_id', $other->id)
            ->exists();
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function age(): ?int
    {
        return $this->birthdate?->age;
    }

    public function avatarUrl(): ?string
    {
        if ($this->avatar_path) {
            return Storage::disk('public')->url($this->avatar_path);
        }

        // The business's account shows the business's logo.
        return $this->is_official ? $this->network?->logoUrl() : null;
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('suspended_at');
    }

    /** Real people only. Use it wherever members are counted or listed. */
    public function scopePeople(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_ai'), false)
            // The business's own account and the platform owner's way in are not members.
            ->where($this->qualifyColumn('is_official'), false)
            ->where($this->qualifyColumn('is_hidden'), false);
    }

    /** Works for the business: an administrator or an operator of its network. */
    public function isStaff(): bool
    {
        return in_array($this->role, ['operator', 'network_admin'], true);
    }

    /**
     * Adds `viewer_follows` and `follows_viewer` flags for the signed-in user.
     */
    public function scopeWithViewerState(Builder $query, ?User $viewer): Builder
    {
        if (! $viewer) {
            return $query;
        }

        if (! $query->getQuery()->columns) {
            $query->select('users.*');
        }

        return $query
            ->selectSub(
                DB::table('follows')->selectRaw('1')
                    ->whereColumn('follows.followed_id', 'users.id')
                    ->where('follows.follower_id', $viewer->id)->limit(1),
                'viewer_follows'
            )
            ->selectSub(
                DB::table('follows')->selectRaw('1')
                    ->whereColumn('follows.follower_id', 'users.id')
                    ->where('follows.followed_id', $viewer->id)->limit(1),
                'follows_viewer'
            );
    }
}
