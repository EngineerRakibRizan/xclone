<?php

namespace Tests\Support;

use App\Ai\Media\MediaCandidate;
use App\Ai\Media\MediaProvider;

/** A media provider for tests: it makes real small JPEGs in memory, no network. */
class FakeMedia implements MediaProvider
{
    public function __construct(public int $count = 5) {}

    public function name(): string
    {
        return 'Pixabay';
    }

    public function images(string $query, int $limit = 20): array
    {
        return array_map(fn (int $i) => new MediaCandidate(
            kind: 'image',
            sourceRef: 'img-'.$i,
            width: 1200, height: 800,
            credit: 'Test Photographer',
            creditUrl: 'https://pixabay.com/x',
            download: fn () => self::jpeg(),
        ), range(1, $this->count));
    }

    public function videos(string $query, int $limit = 20): array
    {
        return array_map(fn (int $i) => new MediaCandidate(
            kind: 'video',
            sourceRef: 'vid-'.$i,
            width: 640, height: 360,
            credit: 'Test Filmmaker',
            creditUrl: 'https://pixabay.com/x',
            download: fn () => 'FAKEMP4',
            duration: 12,
            downloadPoster: fn () => self::jpeg(),
        ), range(1, $this->count));
    }

    private static function jpeg(): string
    {
        $img = imagecreatetruecolor(64, 48);
        imagefilledrectangle($img, 0, 0, 64, 48, imagecolorallocate($img, 40, 90, 200));
        ob_start();
        imagejpeg($img);

        return (string) ob_get_clean();
    }
}
