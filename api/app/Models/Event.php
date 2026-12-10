<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A verified record from a data provider: a market move or a news headline.
 */
#[Fillable(['kind', 'interest_slug', 'symbol', 'title', 'payload', 'source', 'is_simulated', 'url', 'dedupe_key', 'occurred_at'])]
class Event extends Model
{
    public const MARKET_MOVE = 'market_move';

    public const NEWS = 'news';

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'is_simulated' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    public function direction(): ?string
    {
        $change = $this->payload['change_pct'] ?? null;

        return $change === null ? null : ($change >= 0 ? 'up' : 'down');
    }

    /**
     * What readers see in the data card under a post. Every number here came
     * from the provider.
     *
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'title' => $this->title,
            'symbol' => $this->symbol,
            'price' => isset($this->payload['price']) ? (float) $this->payload['price'] : null,
            'currency' => $this->payload['currency'] ?? null,
            'change_pct' => isset($this->payload['change_pct']) ? (float) $this->payload['change_pct'] : null,
            'window_minutes' => $this->payload['window_minutes'] ?? null,
            'as_of' => $this->occurred_at->toIso8601String(),
            'source' => $this->source,
            'simulated' => (bool) $this->is_simulated,
            'url' => $this->url,
            'image_url' => config('xclone.media_enabled') ? ($this->payload['image_url'] ?? null) : null,
        ];
    }
}
