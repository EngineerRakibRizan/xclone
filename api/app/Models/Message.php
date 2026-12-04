<?php

namespace App\Models;

use App\Tenancy\NetworkScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    public const UPDATED_AT = null;

    public const MAX_LENGTH = 1000;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope(new NetworkScope);
    }

    protected function casts(): array
    {
        return ['from_suggestion' => 'boolean', 'created_at' => 'datetime'];
    }

    /** Written by an operator and sent through an AI profile. */
    public function isHumanAssisted(): bool
    {
        return $this->sent_by_operator_id !== null;
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_operator_id');
    }
}
