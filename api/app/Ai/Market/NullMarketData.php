<?php

namespace App\Ai\Market;

/** Used when no market-data provider is configured. */
class NullMarketData implements MarketDataProvider
{
    public function name(): string
    {
        return 'none';
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function prices(array $symbols): array
    {
        return [];
    }
}
