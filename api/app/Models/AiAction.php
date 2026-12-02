<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Log of what an AI account did, or was stopped from doing, and what it cost.
 */
#[Fillable(['user_id', 'type', 'status', 'reason', 'post_id', 'target_post_id', 'event_id', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cost_usd', 'network_id', 'own_key'])]
class AiAction extends Model
{
    public const UPDATED_AT = null;

    public const PUBLISHED = 'published';

    // The safety gate refused the text.
    public const BLOCKED = 'blocked';

    // Nothing suitable to act on, or the budget was spent.
    public const SKIPPED = 'skipped';

    // The text provider returned an error.
    public const FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'cost_usd' => 'float',
            'own_key' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
