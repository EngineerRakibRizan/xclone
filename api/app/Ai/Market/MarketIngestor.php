<?php

namespace App\Ai\Market;

use App\Models\Event;
use Illuminate\Support\Facades\DB;

/**
 * Pulls prices from the provider, stores them, and records an Event when a
 * symbol has moved far enough over the configured window.
 */
class MarketIngestor
{
    public function __construct(private MarketDataProvider $provider) {}

    /** @return int number of new events */
    public function run(): int
    {
        $symbols = config('ai.market.symbols', []);
        $prices = $this->provider->prices(array_keys($symbols));

        if ($prices === []) {
            return 0;
        }

        $now = now();
        $window = (int) config('ai.market.window_minutes');
        $created = 0;

        foreach ($prices as $symbol => $price) {
            $settings = $symbols[$symbol] ?? null;
            if ($settings === null) {
                continue;
            }

            // The comparison point: the newest stored price that is at least
            // one window old, but not so old that the comparison is stale.
            $reference = DB::table('market_quotes')
                ->where('symbol', $symbol)
                ->where('is_simulated', $this->provider->isSimulated())
                ->where('quoted_at', '<=', $now->copy()->subMinutes($window))
                ->where('quoted_at', '>=', $now->copy()->subMinutes($window * 2))
                ->orderByDesc('quoted_at')
                ->value('price');

            DB::table('market_quotes')->insert([
                'symbol' => $symbol,
                'price' => $price,
                'source' => $this->provider->name(),
                'is_simulated' => $this->provider->isSimulated(),
                'quoted_at' => $now,
            ]);

            if ($reference === null || (float) $reference <= 0) {
                continue;
            }

            $change = ($price - (float) $reference) / (float) $reference * 100;

            if (abs($change) < $settings['threshold_pct']) {
                continue;
            }

            $direction = $change >= 0 ? 'up' : 'down';

            // One event per symbol, direction and hour, however often we poll.
            $event = Event::query()->firstOrCreate(
                ['dedupe_key' => "market:{$symbol}:{$direction}:".$now->format('YmdH')],
                [
                    'kind' => Event::MARKET_MOVE,
                    'interest_slug' => $settings['interest'],
                    'symbol' => $symbol,
                    'title' => "{$settings['name']} {$direction} over {$window} minutes",
                    'payload' => [
                        'name' => $settings['name'],
                        'price' => $price,
                        'previous' => (float) $reference,
                        'change_pct' => round($change, 2),
                        'threshold_pct' => $settings['threshold_pct'],
                        'window_minutes' => $window,
                        'currency' => $settings['currency'],
                        'hashtag' => $settings['hashtag'],
                    ],
                    'source' => $this->provider->name(),
                    'is_simulated' => $this->provider->isSimulated(),
                    'occurred_at' => $now,
                ],
            );

            if ($event->wasRecentlyCreated) {
                $created++;
            }
        }

        // Quotes are only needed for the comparison window.
        DB::table('market_quotes')->where('quoted_at', '<', $now->copy()->subDays(2))->delete();

        return $created;
    }
}
