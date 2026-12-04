<?php

namespace App\Models;

use App\Tenancy\NetworkScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A private conversation between two accounts of one network. With an AI
 * account on one side it is "assisted": operators answer for that account.
 */
class Conversation extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope(new NetworkScope);
    }

    protected function casts(): array
    {
        return ['waiting_since' => 'datetime', 'last_message_at' => 'datetime'];
    }

    public function isAssisted(): bool
    {
        return $this->persona_id !== null;
    }

    public function includes(User $user): bool
    {
        return in_array($user->id, [$this->user_one_id, $this->user_two_id], true);
    }

    public function otherId(User $user): int
    {
        return $this->user_one_id === $user->id ? $this->user_two_id : $this->user_one_id;
    }

    /** Conversations the account takes part in. */
    public function scopeOf(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q->where('user_one_id', $user->id)->orWhere('user_two_id', $user->id));
    }

    public function scopeAssisted(Builder $query): Builder
    {
        return $query->whereNotNull('persona_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ConversationNote::class);
    }

    public function lastMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'last_message_id');
    }

    public function userOne(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_one_id');
    }

    public function userTwo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_two_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(User::class, 'persona_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
