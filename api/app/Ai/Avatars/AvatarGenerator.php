<?php

namespace App\Ai\Avatars;

/** Makes one picture from a description. */
interface AvatarGenerator
{
    /** False when no key is saved, so nothing can be made. */
    public function ready(): bool;

    /**
     * @return string the picture's bytes (PNG or JPEG)
     *
     * @throws AvatarUnavailable
     */
    public function generate(string $prompt): string;
}
