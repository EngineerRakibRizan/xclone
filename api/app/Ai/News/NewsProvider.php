<?php

namespace App\Ai\News;

interface NewsProvider
{
    public function name(): string;

    /**
     * Recent headlines for a provider category.
     *
     * @return list<array{id: string, title: string, url: ?string, source: string, image_url?: ?string, published_at: ?string}>
     */
    public function latest(string $category): array;
}
