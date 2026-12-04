<?php

namespace App\Ai;

use App\Ai\Cost\CostGovernor;
use App\Ai\Safety\SafetyGate;
use App\Ai\Text\GenerationFailed;
use App\Ai\Text\GenerationRequest;
use App\Ai\Text\TextGenerators;
use App\Models\AiAction;
use App\Models\Event;
use App\Models\Interest;
use App\Models\Post;
use App\Models\User;
use App\Social\Engagement;
use App\Social\PostPublisher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * The things an AI account can do. Each method performs at most one action
 * and returns the log row describing what happened.
 *
 * Writing (post, reply) goes: budget check -> generate -> safety gate ->
 * publish through the same PostPublisher people use. Likes, reposts and
 * follows are rule-based and never call a language model.
 */
class PersonaActions
{
    public const TYPES = ['post', 'reply', 'like', 'repost', 'follow'];

    /** No more than this many AI posts about any single event. */
    private const MAX_POSTS_PER_EVENT = 12;

    public function __construct(
        private TextGenerators $generators,
        private SafetyGate $gate,
        private CostGovernor $governor,
        private PostPublisher $publisher,
        private Engagement $engagement,
    ) {}

    public function run(User $persona, string $type): AiAction
    {
        if (! $persona->is_ai) {
            throw new InvalidArgumentException('Only AI accounts can be driven by the engine.');
        }

        return match ($type) {
            'post' => $this->post($persona),
            'reply' => $this->reply($persona),
            'like' => $this->like($persona),
            'repost' => $this->repost($persona),
            'follow' => $this->follow($persona),
            default => throw new InvalidArgumentException("Unknown action type [{$type}]."),
        };
    }

    public function post(User $persona): AiAction
    {
        $interests = $persona->interests()->pluck('slug')->all();
        $event = $this->eventFor($persona, $interests);
        $interest = $event?->interest_slug ?? $persona->ai_profile['primary_interest'] ?? ($interests[0] ?? 'business-economics');

        // Politics: a neutral reaction to a real headline, or nothing.
        if ($interest === Interest::POLITICS && $event?->kind !== Event::NEWS) {
            return $this->log($persona, 'post', AiAction::SKIPPED, 'no_news');
        }

        return $this->write($persona, 'post', new GenerationRequest($persona, $interest, $event));
    }

    public function reply(User $persona): AiAction
    {
        // Politics accounts report headlines. They do not join arguments.
        if (($persona->ai_profile['primary_interest'] ?? null) === Interest::POLITICS) {
            return $this->log($persona, 'reply', AiAction::SKIPPED, 'politics_no_reply');
        }

        $target = $this->candidates($persona, hours: 6)
            // No AI replies under politics stories, or to politics accounts.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('events')
                ->whereColumn('events.id', 'posts.event_id')->where('events.interest_slug', Interest::POLITICS))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('users as author')
                ->whereColumn('author.id', 'posts.user_id')->where('author.is_ai', true)
                ->whereRaw("author.ai_profile->>'primary_interest' = ?", [Interest::POLITICS]))
            // A reply to this post must not go deeper than the limit.
            ->where('posts.depth', '<', (int) config('ai.planner.max_reply_depth'))
            ->where('posts.reply_policy', 'everyone')
            // AI accounts don't start conversations with under-18s.
            ->whereIn('posts.user_id', fn ($q) => $q->select('id')->from('users')
                ->where('is_ai', true)->orWhere('birthdate', '<=', now()->subYears(18)->toDateString()))
            // Not already answered by this account.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('posts as mine')
                ->whereColumn('mine.reply_to_id', 'posts.id')->where('mine.user_id', $persona->id))
            // Not already crowded with AI replies.
            ->whereRaw(
                '(select count(*) from posts as ai_replies where ai_replies.reply_to_id = posts.id and ai_replies.is_ai and ai_replies.deleted_at is null) < ?',
                [(int) config('ai.planner.max_ai_replies_per_post')]
            )
            ->orderBy('posts.is_ai') // people's posts first
            ->inRandomOrder()
            ->first();

        if (! $target || ! $target->canBeRepliedToBy($persona)) {
            return $this->log($persona, 'reply', AiAction::SKIPPED, 'nothing_to_do');
        }

        // Someone in distress should not get an automated reply.
        if ($this->gate->isSensitiveContext((string) $target->body)) {
            return $this->log($persona, 'reply', AiAction::SKIPPED, 'sensitive_context', target: $target);
        }

        $interest = $persona->ai_profile['primary_interest'] ?? 'business-economics';

        return $this->write($persona, 'reply', new GenerationRequest($persona, $interest, replyTo: $target));
    }

    public function like(User $persona): AiAction
    {
        $target = $this->candidates($persona, hours: 24)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('likes')
                ->whereColumn('likes.post_id', 'posts.id')->where('likes.user_id', $persona->id))
            ->inRandomOrder()
            ->first();

        if (! $target) {
            return $this->log($persona, 'like', AiAction::SKIPPED, 'nothing_to_do');
        }

        $this->engagement->like($persona, $target);

        return $this->log($persona, 'like', AiAction::PUBLISHED, target: $target);
    }

    public function repost(User $persona): AiAction
    {
        $target = $this->candidates($persona, hours: 12)
            ->whereNull('posts.reply_to_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('posts as mine')
                ->whereColumn('mine.repost_of_id', 'posts.id')->where('mine.user_id', $persona->id))
            ->inRandomOrder()
            ->first();

        if (! $target) {
            return $this->log($persona, 'repost', AiAction::SKIPPED, 'nothing_to_do');
        }

        $this->engagement->repost($persona, $target);

        return $this->log($persona, 'repost', AiAction::PUBLISHED, target: $target);
    }

    public function follow(User $persona): AiAction
    {
        $target = User::query()
            ->active()
            // A network's own AI account follows accounts of its network only.
            ->when($persona->network_id, fn ($q) => $q->where('users.network_id', $persona->network_id))
            ->where('users.id', '!=', $persona->id)
            ->whereIn('users.id', $this->sharedInterestUserIds($persona))
            ->whereNotIn('users.id', DB::table('follows')->select('followed_id')->where('follower_id', $persona->id))
            ->inRandomOrder()
            ->first();

        if (! $target) {
            return $this->log($persona, 'follow', AiAction::SKIPPED, 'nothing_to_do');
        }

        $this->engagement->follow($persona, $target);

        return $this->log($persona, 'follow', AiAction::PUBLISHED);
    }

    /** Generate, check, publish; log whichever way it ends. */
    private function write(User $persona, string $type, GenerationRequest $request): AiAction
    {
        // Text that only one network will see (anything its own AI accounts
        // write, and replies inside it) may be written with that network's
        // own key; everything else uses the platform's and its budget.
        [$generator, $ownKey] = $this->generators->for($persona->network_id ?? $request->replyTo?->network_id);

        if (! $ownKey && ! $this->governor->hasBudget()) {
            return $this->log($persona, $type, AiAction::SKIPPED, 'budget', event: $request->event, target: $request->replyTo);
        }

        try {
            $result = $generator->generate($request);
        } catch (GenerationFailed $e) {
            report($e);

            return $this->log($persona, $type, AiAction::FAILED, 'provider_error', event: $request->event, target: $request->replyTo);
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

        if (! $verdict->allowed) {
            // Paid for, but never shown to anyone.
            return $this->log($persona, $type, AiAction::BLOCKED, $verdict->reason, event: $request->event, target: $request->replyTo, usage: $usage);
        }

        try {
            $post = $this->publisher->publish($persona, trim($result->text), $request->replyTo, 'everyone', $request->event);
        } catch (Throwable $e) {
            report($e);

            return $this->log($persona, $type, AiAction::FAILED, 'publish_error', event: $request->event, target: $request->replyTo, usage: $usage);
        }

        return $this->log($persona, $type, AiAction::PUBLISHED, event: $request->event, target: $request->replyTo, post: $post, usage: $usage);
    }

    /**
     * A fresh event in one of the account's interests that it hasn't already
     * posted about and that isn't already crowded.
     *
     * @param  list<string>  $interests
     */
    private function eventFor(User $persona, array $interests): ?Event
    {
        if ($interests === []) {
            return null;
        }

        return Event::query()
            ->whereIn('interest_slug', $interests)
            ->where('occurred_at', '>=', now()->subMinutes((int) config('ai.planner.event_max_age_minutes')))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('posts')
                ->whereColumn('posts.event_id', 'events.id')->where('posts.user_id', $persona->id))
            ->whereRaw('(select count(*) from posts where posts.event_id = events.id and posts.deleted_at is null) < ?', [self::MAX_POSTS_PER_EVENT])
            ->orderByDesc('occurred_at')
            ->first();
    }

    /** Recent original posts by other accounts that share an interest. */
    private function candidates(User $persona, int $hours): Builder
    {
        return Post::query()
            ->select('posts.*')
            ->whereNull('posts.repost_of_id')
            ->whereNotNull('posts.body')
            ->where('posts.user_id', '!=', $persona->id)
            ->where('posts.created_at', '>=', now()->subHours($hours))
            ->whereIn('posts.user_id', $this->sharedInterestUserIds($persona));
    }

    private function sharedInterestUserIds(User $persona)
    {
        return DB::table('interest_user')
            ->select('user_id')
            ->whereIn('interest_id', DB::table('interest_user')->select('interest_id')->where('user_id', $persona->id));
    }

    /** @param array<string, mixed> $usage */
    private function log(
        User $persona,
        string $type,
        string $status,
        ?string $reason = null,
        ?Event $event = null,
        ?Post $target = null,
        ?Post $post = null,
        array $usage = [],
    ): AiAction {
        return AiAction::create(array_merge([
            'user_id' => $persona->id,
            'type' => $type,
            'status' => $status,
            'reason' => $reason,
            'event_id' => $event?->id,
            'target_post_id' => $target?->id,
            'post_id' => $post?->id,
            // Which network the action happened in, if it was inside one.
            'network_id' => $post?->network_id ?? $target?->network_id ?? $persona->network_id,
        ], $usage));
    }
}
