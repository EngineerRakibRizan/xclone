<?php

namespace App\Ai\Media;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pictures and short videos from Pixabay (royalty-free, commercial use
 * allowed). Per Pixabay's terms the library downloads chosen assets to our
 * own storage rather than hot-linking, and search results are cached.
 */
class PixabayMedia implements MediaProvider
{
    public function __construct(private ?string $key) {}

    public function name(): string
    {
        return 'Pixabay';
    }

    public function images(string $query, int $limit = 20): array
    {
        $rows = $this->get('https://pixabay.com/api/', [
            'q' => $query, 'image_type' => 'photo', 'safesearch' => 'true',
            'orientation' => 'horizontal', 'per_page' => max(3, min(50, $limit)), 'order' => 'popular',
        ]);

        return array_values(array_filter(array_map(function (array $row) {
            $url = $row['largeImageURL'] ?? $row['webformatURL'] ?? null;
            if (! is_string($url)) {
                return null;
            }

            return new MediaCandidate(
                kind: 'image',
                sourceRef: (string) ($row['id'] ?? md5($url)),
                width: (int) ($row['imageWidth'] ?? $row['webformatWidth'] ?? 0),
                height: (int) ($row['imageHeight'] ?? $row['webformatHeight'] ?? 0),
                credit: (string) ($row['user'] ?? 'Pixabay'),
                creditUrl: isset($row['pageURL']) ? (string) $row['pageURL'] : null,
                download: fn () => $this->bytes($url),
            );
        }, $rows)));
    }

    public function videos(string $query, int $limit = 20): array
    {
        $rows = $this->get('https://pixabay.com/api/videos/', [
            'q' => $query, 'safesearch' => 'true', 'per_page' => max(3, min(50, $limit)), 'order' => 'popular',
        ]);

        return array_values(array_filter(array_map(function (array $row) {
            // The "small" rendition keeps files reasonable for a feed.
            $file = $row['videos']['small'] ?? $row['videos']['tiny'] ?? $row['videos']['medium'] ?? null;
            if (! is_array($file) || empty($file['url'])) {
                return null;
            }
            $id = (string) ($row['id'] ?? md5($file['url']));
            // Pixabay serves a poster frame on its CDN by the video id.
            $poster = "https://i.vimeocdn.com/video/{$id}_295x166.jpg";

            return new MediaCandidate(
                kind: 'video',
                sourceRef: $id,
                width: (int) ($file['width'] ?? 0),
                height: (int) ($file['height'] ?? 0),
                credit: (string) ($row['user'] ?? 'Pixabay'),
                creditUrl: isset($row['pageURL']) ? (string) $row['pageURL'] : null,
                download: fn () => $this->bytes((string) $file['url']),
                duration: isset($row['duration']) ? (int) $row['duration'] : null,
                downloadPoster: isset($row['picture_id']) ? fn () => $this->bytes("https://cdn.pixabay.com/video/{$id}/poster.jpg") : null,
            );
        }, $rows)));
    }

    /** @return list<array<string, mixed>> */
    private function get(string $url, array $query): array
    {
        if (! $this->key) {
            return [];
        }

        try {
            $response = Http::timeout(12)->retry(1, 300)->get($url, array_merge(['key' => $this->key], $query));

            if ($response->failed()) {
                Log::warning('Pixabay request failed', ['status' => $response->status()]);

                return [];
            }

            return is_array($response->json('hits')) ? $response->json('hits') : [];
        } catch (Throwable $e) {
            Log::warning('Pixabay request error', ['error' => $e->getMessage()]);

            return [];
        }
    }

    private function bytes(string $url): string
    {
        $response = Http::timeout(30)->get($url);

        if ($response->failed()) {
            throw new MediaUnavailable("Could not download {$url}.");
        }

        return $response->body();
    }
}
