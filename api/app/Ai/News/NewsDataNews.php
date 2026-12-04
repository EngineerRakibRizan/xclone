<?php

namespace App\Ai\News;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Headlines from NewsData.io's "latest" endpoint.
 *
 * Only the headline, source name and link are kept. Article text is not
 * stored or shown.
 */
class NewsDataNews implements NewsProvider
{
    private const ENDPOINT = 'https://newsdata.io/api/1/latest';

    public function __construct(private ?string $key, private string $language = 'en') {}

    public function name(): string
    {
        return 'NewsData.io';
    }

    public function latest(string $category): array
    {
        if (! $this->key) {
            return [];
        }

        try {
            $response = Http::timeout(10)->retry(2, 400, throw: false)->get(self::ENDPOINT, [
                'apikey' => $this->key,
                'category' => $category,
                'language' => $this->language,
            ]);
        } catch (Throwable $e) {
            Log::warning('News request failed', ['error' => $e->getMessage()]);

            return [];
        }

        if ($response->failed() || $response->json('status') !== 'success') {
            Log::warning('News provider returned an error', ['status' => $response->status()]);

            return [];
        }

        $items = [];
        foreach ($response->json('results', []) as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            $id = (string) ($row['article_id'] ?? '');

            if ($title === '' || $id === '') {
                continue;
            }

            $url = $row['link'] ?? null;

            $items[] = [
                'id' => $id,
                'title' => mb_substr($title, 0, 280),
                'url' => is_string($url) && preg_match('/^https?:\/\//i', $url) ? mb_substr($url, 0, 600) : null,
                'source' => (string) ($row['source_name'] ?? $row['source_id'] ?? $this->name()),
                'image_url' => (isset($row['image_url']) && is_string($row['image_url']) && preg_match('/^https?:\/\//i', $row['image_url'])) ? mb_substr($row['image_url'], 0, 500) : null,
                'published_at' => $row['pubDate'] ?? null,
            ];
        }

        return $items;
    }
}
