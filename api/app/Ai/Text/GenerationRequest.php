<?php

namespace App\Ai\Text;

use App\Models\Event;
use App\Models\Post;
use App\Models\User;

/**
 * Everything a generator needs to write one post or reply.
 */
final readonly class GenerationRequest
{
    public function __construct(
        public User $persona,
        /** Interest slug the text should be about, e.g. "gold-commodities". */
        public string $interest,
        /** Verified record to comment on, if any. */
        public ?Event $event = null,
        /** Post being replied to, if this is a reply. */
        public ?Post $replyTo = null,
    ) {}

    public function isReply(): bool
    {
        return $this->replyTo !== null;
    }
}
