<?php

namespace App\Ai\Market;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Made-up prices for development: a random walk from an arbitrary starting
 * number. It lets the whole pipeline run without a data subscription.
 *
 * These are not real prices. Events built from them are flagged
 * `is_simulated`, the web app labels them "Simulated data", and this class
 * refuses to run in production.
 */
class SimulatedMarketData implements MarketDataProvider
{
    public function __construct()
    {
        if (app()->isProduction()) {
            throw new LogicException('Simulated market data cannot be used in production. Set AI_MARKET_DRIVER to a real provider or to "none".');
        }
    }

    public function name(): string
    {
        return 'Simulator';
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function prices(array $symbols): array
    {
        $prices = [];

        foreach ($symbols as $symbol) {
            $last = DB::table('market_quotes')->where('symbol', $symbol)->orderByDesc('quoted_at')->value('price')
                ?? config("ai.market.symbols.{$symbol}.simulated_start", 100);

            // Mostly small steps, with an occasional larger jump so that
            // "move" events actually occur while developing.
            $step = (random_int(-100, 100) / 100) * 0.0015;
            if (random_int(1, 12) === 1) {
                $step += (random_int(0, 1) ? 1 : -1) * (random_int(60, 250) / 10000);
            }

            $prices[$symbol] = round(((float) $last) * (1 + $step), 6);
        }

        return $prices;
    }
}
