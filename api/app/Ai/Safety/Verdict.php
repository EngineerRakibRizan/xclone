<?php

namespace App\Ai\Safety;

final readonly class Verdict
{
    private function __construct(public bool $allowed, public ?string $reason = null) {}

    public static function allow(): self
    {
        return new self(true);
    }

    public static function block(string $reason): self
    {
        return new self(false, $reason);
    }
}
