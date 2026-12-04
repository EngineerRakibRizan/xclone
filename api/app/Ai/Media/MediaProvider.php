<?php

namespace App\Ai\Media;

interface MediaProvider
{
    public function name(): string;

    /**
     * Candidate pictures for a search term. Caching and downloading are the
     * library's job, not the provider's.
     *
     * @return list<MediaCandidate>
     */
    public function images(string $query, int $limit = 20): array;

    /** @return list<MediaCandidate> */
    public function videos(string $query, int $limit = 20): array;
}
