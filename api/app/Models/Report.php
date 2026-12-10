<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A member's complaint about a post, for the business's staff to settle. */
class Report extends Model
{
    public const REASONS = ['spam', 'abuse', 'scam', 'wrong', 'other'];

    public const OPEN = 'open';

    public const REMOVED = 'removed';

    public const DISMISSED = 'dismissed';

    /** About a shared profile's post, which only the platform owner can remove. */
    public const ESCALATED = 'escalated';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class)->withTrashed();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
