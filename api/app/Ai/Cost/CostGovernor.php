<?php

namespace App\Ai\Cost;

use App\Ai\Text\GenerationResult;
use App\Models\AiAction;
use App\Platform\Settings;

/**
 * Tracks what the engine spends on text generation and stops it writing when
 * the daily budget is used up.
 */
class CostGovernor
{
    public function __construct(private Settings $settings) {}

    public function costOf(GenerationResult $result): float
    {
        if ($result->model === null) {
            return 0.0;
        }

        // A model missing from the price list is costed at the dearest known
        // rate, so an unlisted model can never run up spend unnoticed.
        $rates = $this->ratesFor($result->model)
            ?? collect($this->settings->pricing())->sortByDesc('output')->first()
            ?? ['input' => 0, 'output' => 0, 'cache_read' => 0];

        return ($result->inputTokens * $rates['input']
            + $result->outputTokens * $rates['output']
            + $result->cacheReadTokens * $rates['cache_read']) / 1_000_000;
    }

    public function spentToday(): float
    {
        // Text paid for with a network's own key is that network's bill.
        return (float) AiAction::query()
            ->where('created_at', '>=', now()->startOfDay())
            ->where('own_key', false)
            ->sum('cost_usd');
    }

    public function dailyBudget(): float
    {
        return (float) $this->settings->get('ai.daily_budget_usd');
    }

    public function hasBudget(): bool
    {
        return $this->spentToday() < $this->dailyBudget();
    }

    /**
     * Match "claude-haiku-5-5" and dated ids such as "claude-haiku-5-5-20261007".
     *
     * @return array{input: float, output: float, cache_read: float}|null
     */
    private function ratesFor(string $model): ?array
    {
        foreach ($this->settings->pricing() as $name => $rates) {
            if ($model === $name || str_starts_with($model, $name.'-')) {
                return $rates;
            }
        }

        return null;
    }
}
