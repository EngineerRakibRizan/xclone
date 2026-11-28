<?php

namespace App\Ai\Market;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Live prices from Twelve Data's /price endpoint.
 *
 * Showing prices to the public needs a plan that licenses display use; check
 * the terms of your subscription before going live.
 */
class TwelveDataMarketData implements MarketDataProvider
{
    private const ENDPOINT = 'https://api.twelvedata.com/price';

    public function __construct(private ?string $key) {}

    public function name(): string
    {
        return 'Twelve Data';
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function prices(array $symbols): array
    {
        if (! $this->key || $symbols === []) {
            return [];
        }

        try {
            $response = Http::timeout(10)->retry(2, 400, throw: false)->get(self::ENDPOINT, [
                'symbol' => implode(',', $symbols),
                'apikey' => $this->key,
            ]);
        } catch (Throwable $e) {
            Log::warning('Market data request failed', ['error' => $e->getMessage()]);

            return [];
        }

        if ($response->failed() || $response->json('status') === 'error') {
            Log::warning('Market data provider returned an error', ['status' => $response->status(), 'message' => $response->json('message')]);

            return [];
        }

        $body = $response->json();

        // One symbol: {"price": "..."}. Several: {"XAU/USD": {"price": "..."}, ...}.
        if (count($symbols) === 1 && isset($body['price'])) {
            $body = [$symbols[0] => $body];
        }

        $prices = [];
        foreach ($symbols as $symbol) {
            $price = $body[$symbol]['price'] ?? null;
            // A symbol the plan doesn't cover comes back as an error entry;
            // it is skipped, never guessed.
            if (is_numeric($price) && (float) $price > 0) {
                $prices[$symbol] = (float) $price;
            }
        }

        return $prices;
    }
}
