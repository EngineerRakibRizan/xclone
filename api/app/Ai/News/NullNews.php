<?php

namespace App\Ai\News;

/** Used when no news provider is configured. */
class NullNews implements NewsProvider
{
    public function name(): string
    {
        return 'none';
    }

    public function latest(string $category): array
    {
        return [];
    }
}
