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
        /** A private message to draft an answer to, for an operator to review. */
        public ?string $message = null,
        /** A hashtag people are using right now, to join in on. Without the #. */
        public ?string $trend = null,
        /** What a fresh post is: "opinion", "question" or "discussion". */
        public ?string $kind = null,
        /** How a reply responds: "agree", "add", "followup", "pushback" or "answer". */
        public ?string $move = null,
        /** The post that started the thread, when the reply is to a reply. */
        public ?Post $thread = null,
        /** What was wrong with the previous draft, when this is a second try. */
        public ?string $redo = null,
        /**
         * Writing notes to use in place of the saved ones, for trying out a
         * change on the dashboard before it is saved.
         *
         * @var array{platform?: array{voice: string, avoid: string}, network?: array{voice: string, avoid: string}}|null
         */
        public ?array $notes = null,
    ) {}

    /** The same request again, with a note on what gave the first draft away. */
    public function again(string $why): self
    {
        return new self($this->persona, $this->interest, $this->event, $this->replyTo, $this->message, $this->trend, $this->kind, $this->move, $this->thread, $why, $this->notes);
    }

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
