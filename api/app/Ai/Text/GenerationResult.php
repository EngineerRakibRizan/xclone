<?php

namespace App\Ai\Text;

final readonly class GenerationResult
{
    public function __construct(
        public string $text,
        /** Null for the built-in template generator, which costs nothing. */
        public ?string $model = null,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $cacheReadTokens = 0,
    ) {}
}
