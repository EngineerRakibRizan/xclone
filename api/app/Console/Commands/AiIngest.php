<?php

namespace App\Console\Commands;

use App\Ai\Market\MarketIngestor;
use App\Ai\News\NewsIngestor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:ingest {--market : Only market data} {--news : Only news}')]
#[Description('Fetch market prices and news headlines, and record events for AI accounts to react to')]
class AiIngest extends Command
{
    public function handle(MarketIngestor $market, NewsIngestor $news): int
    {
        $both = ! $this->option('market') && ! $this->option('news');

        if ($both || $this->option('market')) {
            $this->line('Market: '.$market->run().' new events (driver: '.config('ai.market.driver').')');
        }

        if ($both || $this->option('news')) {
            $this->line('News: '.$news->run().' new events (driver: '.config('ai.news.driver').')');
        }

        return self::SUCCESS;
    }
}
