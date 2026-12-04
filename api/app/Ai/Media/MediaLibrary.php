<?php

namespace App\Ai\Media;

use App\Models\Media;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Finds a picture or short video for a post and keeps it in our own storage.
 *
 * Search results are cached for a day (Pixabay asks for this), a chosen
 * asset is downloaded once and reused by its source id, and a plain-language
 * credit is kept with it. If anything fails, the post simply goes out
 * without a picture.
 */
class MediaLibrary
{
    /** Search terms per topic, picked at random so a topic isn't one photo. */
    private const TERMS = [
        'gold-commodities' => ['gold bars', 'gold bullion', 'commodities trading', 'precious metals', 'oil rig'],
        'forex' => ['currency exchange', 'forex trading', 'banknotes', 'stock ticker', 'trading desk'],
        'crypto' => ['cryptocurrency', 'bitcoin', 'blockchain', 'digital finance', 'crypto mining'],
        'stocks' => ['stock market', 'trading floor', 'financial charts', 'wall street', 'investment'],
        'football-sports' => ['football stadium', 'soccer ball', 'athletics track', 'sports crowd', 'football pitch'],
        'technology-ai' => ['technology', 'data center', 'circuit board', 'robot', 'coding screen'],
        'business-economics' => ['business meeting', 'city skyline', 'office building', 'handshake', 'economy'],
        'breaking-news' => ['newspaper', 'city street', 'microphone press', 'world map', 'television studio'],
        'politics-world-news' => ['parliament building', 'world flags', 'city hall', 'globe'],
        'general-discussion' => ['coffee cup', 'morning city', 'desk workspace', 'park bench', 'bookshelf'],
        'entertainment' => ['cinema', 'concert stage', 'film clapperboard', 'theatre', 'festival crowd'],
    ];

    public function __construct(private MediaProvider $provider) {}

    public function enabled(): bool
    {
        return ! $this->provider instanceof NullMedia;
    }

    /** A picture for a topic, stored and ready to attach, or null. */
    public function imageFor(string $interest): ?Media
    {
        return $this->pick('image', $interest);
    }

    public function videoFor(string $interest): ?Media
    {
        return $this->pick('video', $interest);
    }

    private function pick(string $kind, string $interest): ?Media
    {
        if (! $this->enabled()) {
            return null;
        }

        $terms = self::TERMS[$interest] ?? self::TERMS['general-discussion'];
        $query = $terms[array_rand($terms)];

        try {
            // One cache entry per (kind, query) for a day: Pixabay asks that
            // results be cached, and it spares the quota.
            $refs = Cache::remember("media:{$kind}:".md5($query), now()->addDay(), function () use ($kind, $query) {
                $found = $kind === 'video' ? $this->provider->videos($query) : $this->provider->images($query);

                return collect($found)->map(fn (MediaCandidate $c) => [
                    'kind' => $c->kind, 'source_ref' => $c->sourceRef, 'width' => $c->width, 'height' => $c->height,
                    'credit' => $c->credit, 'credit_url' => $c->creditUrl, 'duration' => $c->duration,
                ])->all();
            });

            if (! $refs) {
                return null;
            }

            $meta = $refs[array_rand($refs)];

            // Already downloaded before: reuse it.
            if ($existing = Media::query()->where('source', $this->provider->name())->where('source_ref', $meta['source_ref'])->first()) {
                return $existing;
            }

            // Fetch again (uncached list holds the download closures) and find this ref.
            $candidates = $kind === 'video' ? $this->provider->videos($query) : $this->provider->images($query);
            $candidate = collect($candidates)->firstWhere('sourceRef', $meta['source_ref']) ?? collect($candidates)->first();

            return $candidate ? $this->store($candidate, $query) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Downloads a candidate to the public disk and records it. */
    public function store(MediaCandidate $candidate, string $alt): Media
    {
        $disk = Storage::disk('public');
        $ext = $candidate->kind === 'video' ? 'mp4' : 'jpg';
        $path = 'media/'.Str::random(2).'/'.Str::uuid()->toString().'.'.$ext;

        $disk->put($path, ($candidate->download)(), 'public');

        $posterPath = null;
        if ($candidate->kind === 'video' && $candidate->downloadPoster) {
            try {
                $posterPath = 'media/'.Str::random(2).'/'.Str::uuid()->toString().'.jpg';
                $disk->put($posterPath, ($candidate->downloadPoster)(), 'public');
            } catch (Throwable) {
                $posterPath = null;
            }
        }

        return Media::create([
            'kind' => $candidate->kind,
            'source' => $this->provider->name(),
            'source_ref' => $candidate->sourceRef,
            'path' => $path,
            'poster_path' => $posterPath,
            'width' => $candidate->width,
            'height' => $candidate->height,
            'duration' => $candidate->duration,
            'alt' => mb_substr($alt, 0, 290),
            'credit' => mb_substr($candidate->credit, 0, 110),
            'credit_url' => $candidate->creditUrl,
        ]);
    }

    /**
     * Stores a news article's own thumbnail (from the headline feed) so the
     * link card can show it. Deduplicated by the image URL.
     */
    public function storeNewsImage(string $imageUrl, string $alt): ?Media
    {
        $ref = mb_substr($imageUrl, 0, 185);

        if ($existing = Media::query()->where('source', 'news')->where('source_ref', $ref)->first()) {
            return $existing;
        }

        try {
            $response = Http::timeout(20)->get($imageUrl);
            if ($response->failed() || ! str_starts_with((string) $response->header('Content-Type'), 'image/')) {
                return null;
            }

            $path = 'media/news/'.Str::uuid()->toString().'.jpg';
            Storage::disk('public')->put($path, $response->body(), 'public');

            return Media::create([
                'kind' => 'image', 'source' => 'news', 'source_ref' => $ref, 'path' => $path,
                'width' => 0, 'height' => 0, 'alt' => mb_substr($alt, 0, 290), 'credit' => null,
            ]);
        } catch (Throwable) {
            return null;
        }
    }
}
