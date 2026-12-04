<?php

namespace App\Ai\Media;

/** When no media provider is configured: posts carry no pictures. */
class NullMedia implements MediaProvider
{
    public function name(): string
    {
        return 'none';
    }

    public function images(string $query, int $limit = 20): array
    {
        return [];
    }

    public function videos(string $query, int $limit = 20): array
    {
        return [];
    }
}
