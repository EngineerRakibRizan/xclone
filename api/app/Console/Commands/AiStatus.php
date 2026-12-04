<?php

namespace App\Console\Commands;

use App\Ai\Cost\CostGovernor;
use App\Models\AiAction;
use App\Models\Event;
use App\Models\User;
use App\Platform\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:status')]
#[Description('Show what the AI engine has done today and what it has spent')]
class AiStatus extends Command
{
    public function handle(CostGovernor $governor): int
    {
        $this->line('Engine: '.(app(Settings::class)->engineEnabled() ? 'on' : 'off'));
        $this->line('Drivers: text='.config('ai.text.driver').', market='.config('ai.market.driver').', news='.config('ai.news.driver'));
        $this->line(sprintf('Spend today: $%.4f of $%.2f', $governor->spentToday(), $governor->dailyBudget()));

        $accounts = User::query()->where('is_ai', true);
        $this->line(sprintf(
            'AI accounts: %d (%d paused, %d due now)',
            (clone $accounts)->count(),
            (clone $accounts)->where('ai_paused', true)->count(),
            (clone $accounts)->where('ai_paused', false)->where(fn ($q) => $q->whereNull('ai_next_action_at')->orWhere('ai_next_action_at', '<=', now()))->count(),
        ));
        $this->line('Events in the last 3 hours: '.Event::query()->where('occurred_at', '>=', now()->subHours(3))->count());

        $rows = AiAction::query()
            ->where('created_at', '>=', now()->startOfDay())
            ->selectRaw('type, status, coalesce(reason, \'\') as reason, count(*) as total, sum(cost_usd) as cost')
            ->groupBy('type', 'status', 'reason')
            ->orderBy('type')->orderBy('status')
            ->get()
            ->map(fn ($row) => [$row->type, $row->status, $row->reason, $row->total, sprintf('$%.4f', $row->cost)]);

        $this->newLine();
        $rows->isEmpty()
            ? $this->line('No actions yet today.')
            : $this->table(['Action', 'Result', 'Reason', 'Count', 'Cost'], $rows->all());

        return self::SUCCESS;
    }
}
