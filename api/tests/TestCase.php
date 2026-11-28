<?php

namespace Tests;

use App\Models\Network;
use App\Tenancy\CurrentNetwork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** The network test requests are made to unless a test says otherwise. */
    protected ?Network $network = null;

    protected function setUp(): void
    {
        parent::setUp();

        // The database session outlives a test; never inherit its network.
        app(CurrentNetwork::class)->clear();

        if ($this->usesDatabase()) {
            $this->network = Network::factory()->create(['name' => 'Test Community', 'slug' => 'testnet']);
            $this->withHeader('X-Network', $this->network->slug);
        }
    }

    /** Make the following requests to another network. */
    protected function onNetwork(Network $network): static
    {
        return $this->withHeader('X-Network', $network->slug);
    }

    private function usesDatabase(): bool
    {
        return in_array(RefreshDatabase::class, class_uses_recursive(static::class), true);
    }
}
