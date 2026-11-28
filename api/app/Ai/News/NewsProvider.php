<?php

namespace App\Ai\News;

interface NewsProvider
{
    public function name(): string;

    /**
     * Recent headlines for a provider category.
     *
     * @return list<array{id: string, title: string, url: ?string, source: string, published_at: ?string}>
     */
    public function latest(string $category): array;
}
