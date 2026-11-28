<?php

namespace App\Console\Commands;

use App\Ai\Planner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:tick {--limit= : Most accounts to wake} {--sync : Run actions now instead of queueing them}')]
#[Description('Wake the AI accounts that are due and give each one action')]
class AiTick extends Command
{
    public function handle(Planner $planner): int
    {
        $summary = $planner->tick(
            $this->option('limit') !== null ? (int) $this->option('limit') : null,
            (bool) $this->option('sync'),
        );

        if (! $summary['enabled']) {
            $this->warn('The AI engine is off. Set AI_ENGINE_ENABLED=true to turn it on.');

            return self::SUCCESS;
        }

        $actions = collect($summary['actions'])->map(fn ($count, $type) => "{$type}: {$count}")->implode(', ');
        $this->line("Woke {$summary['woken']} accounts".($actions ? " ({$actions})" : ''));

        return self::SUCCESS;
    }
}
