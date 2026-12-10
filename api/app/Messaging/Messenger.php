<?php

namespace App\Messaging;

use App\Ai\Cost\CostGovernor;
use App\Ai\Safety\SafetyGate;
use App\Ai\Text\GenerationFailed;
use App\Ai\Text\GenerationRequest;
use App\Ai\Text\TextGenerators;
use App\Models\AiAction;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Private messages between two accounts of one network.
 *
 * The rules that matter live here:
 *   - an AI account never starts a conversation and never answers by itself:
 *     a message to one waits for an operator, whose answer is stored with
 *     the operator's id so it is always shown as human-assisted
 *   - members under 18 cannot message AI accounts, and an adult can message
 *     a member under 18 only if that member follows them
 *   - only the two participants can read a conversation between people;
 *     operators see the conversations held with AI accounts and no others
 */
class Messenger
{
    public function __construct(
        private TextGenerators $generators,
        private SafetyGate $gate,
        private CostGovernor $governor,
    ) {}

    /** Finds the conversation between the two, or starts it. */
    public function open(User $from, User $to): Conversation
    {
        if ($from->is_ai || $from->is_official) {
            $this->refuse('AI accounts do not start conversations.');
        }

        if ($to->is_hidden) {
            abort(404);
        }

        // Answered by the business's staff from the console.
        $assisted = $to->is_ai || $to->is_official;

        if ($from->id === $to->id) {
            $this->refuse('You cannot message yourself.');
        }

        if ($to->isSuspended()) {
            $this->refuse('This account cannot receive messages.');
        }

        [$one, $two] = $from->id < $to->id ? [$from->id, $to->id] : [$to->id, $from->id];

        $existing = Conversation::query()->where('network_id', $from->network_id)
            ->where('user_one_id', $one)->where('user_two_id', $two)->first();

        if ($existing) {
            return $existing;
        }

        $minor = fn (User $user) => $user->age() !== null && $user->age() < 18;

        if ($to->is_ai && $minor($from)) {
            $this->refuse('Messaging AI accounts is for members aged 18 and over.');
        }

        if (! $to->is_ai && $minor($to) && ! $minor($from)
            && ! DB::table('follows')->where('follower_id', $to->id)->where('followed_id', $from->id)->exists()) {
            $this->refuse('This member only receives messages from accounts they follow.');
        }

        return Conversation::query()->create([
            'network_id' => $from->network_id,
            'user_one_id' => $one,
            'user_two_id' => $two,
            'persona_id' => $assisted ? $to->id : null,
            'member_id' => $assisted ? $from->id : null,
        ]);
    }

    /** A participant writes. In an assisted conversation that is always the member. */
    public function send(Conversation $conversation, User $sender, string $body): Message
    {
        if (! $conversation->includes($sender) || $sender->is_ai) {
            abort(404);
        }

        return DB::transaction(function () use ($conversation, $sender, $body) {
            $message = $this->store($conversation, $sender->id, $body);

            if ($conversation->isAssisted()) {
                // Now waiting for an operator, since the first unanswered message.
                $conversation->waiting_since ??= $message->created_at;
            }

            $conversation->save();
            $this->markRead($conversation, $sender);

            return $message;
        });
    }

    /**
     * An operator answers through the AI profile. The message appears from
     * the AI account and records who wrote it, which is what marks it as
     * human-assisted for the member.
     */
    public function replyAsPersona(Conversation $conversation, User $operator, string $body, bool $fromSuggestion = false): Message
    {
        if (! $conversation->isAssisted()) {
            abort(404);
        }

        return DB::transaction(function () use ($conversation, $operator, $body, $fromSuggestion) {
            $message = $this->store($conversation, $conversation->persona_id, $body, [
                'sent_by_operator_id' => $operator->id,
                'from_suggestion' => $fromSuggestion,
            ]);

            $conversation->waiting_since = null;
            $conversation->assigned_to ??= $operator->id;
            $conversation->save();

            return $message;
        });
    }

    /**
     * An AI-written draft for the operator to read, edit and send, or ignore.
     * It is never sent by itself. It passes the same safety gate as every
     * AI post, so it contains no prices and no advice.
     */
    public function suggest(Conversation $conversation): string
    {
        if (! $conversation->isAssisted()) {
            abort(404);
        }

        $last = $conversation->messages()->where('sender_id', $conversation->member_id)->latest('id')->first();

        if (! $last) {
            $this->refuse('There is no message from the member to answer yet.', 'suggestion');
        }

        if ($this->gate->isSensitiveContext($last->body)) {
            $this->refuse('This message may come from someone in distress. Please answer it yourself.', 'suggestion');
        }

        $persona = $conversation->persona;
        [$generator, $ownKey] = $this->generators->for($conversation->network_id);

        if (! $ownKey && ! $this->governor->hasBudget()) {
            $this->refuse('Today\'s AI budget is used up, so no suggestion can be written.', 'suggestion');
        }

        $log = fn (string $status, ?string $reason = null, array $usage = []) => AiAction::create(array_merge([
            'user_id' => $persona->id, 'type' => 'suggestion', 'status' => $status, 'reason' => $reason, 'network_id' => $conversation->network_id,
        ], $usage));

        try {
            $result = $generator->generate(new GenerationRequest(
                $persona, $persona->ai_profile['primary_interest'] ?? 'general-discussion', message: $last->body,
            ));
        } catch (GenerationFailed $e) {
            report($e);
            $log(AiAction::FAILED, 'provider_error');
            $this->refuse('The AI provider did not answer. Try again, or write the reply yourself.', 'suggestion');
        }

        $usage = [
            'model' => $result->model,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'cache_read_tokens' => $result->cacheReadTokens,
            'cost_usd' => $this->governor->costOf($result),
            'own_key' => $ownKey,
        ];

        $verdict = $this->gate->check($result->text, $persona);

        if (! $verdict->allowed && $verdict->reason !== 'duplicate') {
            $log(AiAction::BLOCKED, $verdict->reason, $usage);
            $this->refuse('The suggestion was held back by the safety rules. Please write the reply yourself.', 'suggestion');
        }

        $log(AiAction::PUBLISHED, null, $usage);

        return mb_substr(trim($result->text), 0, Message::MAX_LENGTH);
    }

    public function markRead(Conversation $conversation, User $user): void
    {
        DB::table('conversation_reads')->upsert(
            [['conversation_id' => $conversation->id, 'user_id' => $user->id, 'last_read_message_id' => (int) $conversation->last_message_id]],
            ['conversation_id', 'user_id'],
            ['last_read_message_id'],
        );
    }

    /** Conversations with something new for this account. */
    public function unreadCount(User $user): int
    {
        return Conversation::query()->of($user)
            ->whereNotNull('last_message_id')
            ->whereRaw('last_message_id > coalesce((select r.last_read_message_id from conversation_reads r where r.conversation_id = conversations.id and r.user_id = ?), 0)', [$user->id])
            ->count();
    }

    /** @param array<string, mixed> $extra */
    private function store(Conversation $conversation, int $senderId, string $body, array $extra = []): Message
    {
        $body = trim($body);

        if ($body === '' || mb_strlen($body) > Message::MAX_LENGTH) {
            $this->refuse('A message has between 1 and '.Message::MAX_LENGTH.' characters.', 'body');
        }

        $message = Message::query()->create(array_merge([
            'conversation_id' => $conversation->id,
            'network_id' => $conversation->network_id,
            'sender_id' => $senderId,
            'body' => $body,
            'created_at' => now(),
        ], $extra));

        $conversation->last_message_id = $message->id;
        $conversation->last_message_at = $message->created_at;

        return $message;
    }

    private function refuse(string $message, string $field = 'username'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
