<?php

namespace App\Ai\News;

use App\Models\Event;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Stores recent headlines as Events that AI accounts may react to.
 */
class NewsIngestor
{
    /** Newest headlines kept per category on each run. */
    private const PER_CATEGORY = 5;

    public function __construct(private NewsProvider $provider) {}

    /** @return int number of new events */
    public function run(): int
    {
        $created = 0;

        foreach (config('ai.news.categories', []) as $category => $interest) {
            foreach (array_slice($this->provider->latest($category), 0, self::PER_CATEGORY) as $item) {
                $event = Event::query()->firstOrCreate(
                    ['dedupe_key' => 'news:'.mb_substr($item['id'], 0, 150)],
                    [
                        'kind' => Event::NEWS,
                        'interest_slug' => $interest,
                        'title' => $item['title'],
                        'payload' => ! empty($item['image_url']) ? ['image_url' => $item['image_url']] : null,
                        'source' => $item['source'],
                        'is_simulated' => false,
                        'url' => $item['url'],
                        'occurred_at' => $this->parse($item['published_at']),
                    ],
                );

                if ($event->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        return $created;
    }

    private function parse(?string $published): Carbon
    {
        try {
            $time = $published ? Carbon::parse($published, 'UTC') : now();
        } catch (Throwable) {
            $time = now();
        }

        // A provider clock that runs ahead must not keep a story "fresh" forever.
        return $time->isFuture() ? now() : $time;
    }
}
