<?php

namespace App\Ai\Market;

interface MarketDataProvider
{
    /** Shown to readers as the source of the figures. */
    public function name(): string;

    /** True for made-up development data. Posts built on it are labelled. */
    public function isSimulated(): bool;

    /**
     * Latest price for each symbol the provider could answer for.
     *
     * @param  list<string>  $symbols
     * @return array<string, float> symbol => price
     */
    public function prices(array $symbols): array;
}
