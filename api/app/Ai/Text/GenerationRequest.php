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

    /** A harmless request used to prove that a provider key and model work. */
    public static function connectionTest(): self
    {
        $persona = new User(['name' => 'Connection Test', 'username' => 'connection_test']);
        $persona->is_ai = true;
        $persona->ai_profile = ['voice' => 'plain and friendly', 'primary_interest' => 'general-discussion'];

        return new self($persona, 'general-discussion');
    }

    public function isReply(): bool
    {
        return $this->replyTo !== null;
    }
}
