<?php

namespace App\Ai\Media;

/**
 * One asset a provider found, before it is downloaded. `fetch()` returns the
 * bytes to store; a video also carries its poster bytes.
 */
class MediaCandidate
{
    /** @param callable(): string $download  returns the file's bytes */
    public function __construct(
        public string $kind,            // image | video
        public string $sourceRef,
        public int $width,
        public int $height,
        public string $credit,
        public ?string $creditUrl,
        public $download,
        public ?int $duration = null,
        /** @var null|callable(): string */
        public $downloadPoster = null,
    ) {}
}
