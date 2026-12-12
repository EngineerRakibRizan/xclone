<?php

namespace App\Ai;

use App\Ai\Cost\CostGovernor;
use App\Ai\Media\MediaLibrary;
use App\Ai\MemberReplies;
use App\Ai\Persona\Behaviour;
use App\Ai\Safety\SafetyGate;
use App\Ai\Safety\MoneyClaims;
use App\Ai\Safety\StyleCheck;
use App\Ai\Text\GenerationFailed;
use App\Ai\Text\GenerationRequest;
use App\Ai\Text\GenerationResult;
use App\Ai\Text\TextGenerators;
use App\Models\AiAction;
use App\Models\Event;
use App\Models\Interest;
use App\Models\Post;
use App\Models\User;
use App\Networks\AboutTheBusiness;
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
        private MediaLibrary $media,
        private \App\Platform\Settings $settings,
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

        // Nothing verified to react to: now and then, join a hashtag that
        // people in the account's own network are using.
        $trend = ! $event && $interest !== Interest::POLITICS && random_int(1, 100) <= (int) config('ai.planner.trend_chance')
            ? $this->trendFor($persona)
            : null;

        // With nothing to react to, the profile's role decides what it
        // writes: a view of its own, a question to the room, or a claim put
        // up for discussion. An asker turns a headline into a question too.
        $kind = match (true) {
            $interest === Interest::POLITICS, $trend !== null => null,
            $event === null => Behaviour::postKind($persona),
            $event->kind === Event::NEWS && Behaviour::roleOf($persona) === 'asker' => 'question',
            default => null,
        };

        return $this->write($persona, 'post', new GenerationRequest($persona, $interest, $event, trend: $trend, kind: $kind));
    }

    /**
     * A hashtag members of the account's network have used in the last day.
     *
     * Only a network's own AI accounts do this. A shared account's posts are
     * seen by every network, so it must not carry one network's private
     * talking points into the others. Hashtags that look political are left
     * alone, and so is one that AI accounts have already picked up enough.
     */
    private function trendFor(User $persona): ?string
    {
        if ($persona->network_id === null) {
            return null;
        }

        $people = 'sum(case when posts.is_ai then 0 else 1 end)';
        $ai = 'sum(case when posts.is_ai then 1 else 0 end)';

        $tags = DB::table('hashtag_post')
            ->join('hashtags', 'hashtags.id', '=', 'hashtag_post.hashtag_id')
            ->join('posts', 'posts.id', '=', 'hashtag_post.post_id')
            ->whereNull('posts.deleted_at')
            ->where('posts.network_id', $persona->network_id)
            ->where('posts.created_at', '>=', now()->subDay())
            ->groupBy('hashtags.tag')
            ->havingRaw("{$people} >= 1")
            ->havingRaw("{$ai} < ?", [(int) config('ai.planner.max_ai_posts_per_trend')])
            ->orderByRaw("{$people} desc")
            ->limit(8)
            ->pluck('hashtags.tag')
            ->reject(fn (string $tag) => (bool) preg_match('/vote|elect|politic|president|minister|parliament|senat|congress|referendum|campaign|protest|party|regime|war$|^war/i', $tag))
            ->values();

        return $tags->isEmpty() ? null : $tags->random();
    }

    /**
     * @param  Post|null  $only  answer this post and no other (a member's post that is due its first reply)
     */
    public function reply(User $persona, ?Post $only = null): AiAction
    {
        // Politics accounts report headlines. They do not join arguments.
        if (($persona->ai_profile['primary_interest'] ?? null) === Interest::POLITICS) {
            return $this->log($persona, 'reply', AiAction::SKIPPED, 'politics_no_reply');
        }

        [$memberCap, $memberCapBindings] = MemberReplies::capSql();

        $target = $this->candidates($persona, hours: 24)
            ->when($only, fn ($q) => $q->where('posts.id', $only->id))
            // A person's post can be answered for a day; AI posts only while fresh.
            ->where(fn ($q) => $q->where('posts.is_ai', false)->orWhere('posts.created_at', '>=', now()->subHours(6)))
            // No AI replies under politics stories, or to politics accounts.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('events')
                ->whereColumn('events.id', 'posts.event_id')->where('events.interest_slug', Interest::POLITICS))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('users as author')
                ->whereColumn('author.id', 'posts.user_id')->where('author.is_ai', true)
                ->whereRaw("author.ai_profile->>'primary_interest' = ?", [Interest::POLITICS]))
            // Not a post about the business itself, or a thread that began with
            // one. Those are for the business's own team to answer.
            ->tap(fn ($q) => $this->leaveBusinessQuestions($q, $persona))
            // A reply to this post must not go deeper than the limit.
            ->where('posts.depth', '<', (int) config('ai.planner.max_reply_depth'))
            ->where('posts.reply_policy', 'everyone')
            // AI accounts don't start conversations with under-18s.
            ->whereIn('posts.user_id', fn ($q) => $q->select('id')->from('users')
                ->where('is_ai', true)->orWhere('birthdate', '<=', now()->subYears(18)->toDateString()))
            // Not already answered by this account.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('posts as mine')
                ->whereColumn('mine.reply_to_id', 'posts.id')->where('mine.user_id', $persona->id))
            // Not already crowded with AI replies. A member's post gets as many
            // as its network allows (none where answering is off); an AI
            // account's own post may grow into a longer thread.
            ->whereRaw(
                '(select count(*) from posts as ai_replies where ai_replies.reply_to_id = posts.id and ai_replies.is_ai and ai_replies.deleted_at is null)'
                ." < (case when posts.is_ai then ?::int else {$memberCap} end)",
                [(int) config('ai.planner.max_ai_replies_per_ai_post'), ...$memberCapBindings]
            )
            // Nobody holds forth: a few turns in any one thread, then move on.
            ->whereRaw(
                '(select count(*) from posts as turns where turns.user_id = ? and turns.deleted_at is null'
                .' and coalesce(turns.root_id, turns.id) = coalesce(posts.root_id, posts.id)) < ?',
                [$persona->id, (int) config('ai.planner.max_own_posts_per_thread')]
            )
            ->orderBy('posts.is_ai') // people's posts first
            // Most of the time, go where a conversation is: someone who
            // answered this account, then open questions. Otherwise anywhere,
            // so ordinary posts get replies too.
            ->when(random_int(1, 100) <= 70, fn ($q) => $q->orderByRaw(
                'case when exists (select 1 from posts as parent where parent.id = posts.reply_to_id and parent.user_id = ?) then 0'
                ." when posts.body like '%?%' then 1 else 2 end",
                [$persona->id]
            ))
            ->inRandomOrder()
            ->first();

        if (! $target || ! $target->canBeRepliedToBy($persona)) {
            return $this->log($persona, 'reply', AiAction::SKIPPED, 'nothing_to_do');
        }

        // Someone in distress should not get an automated reply.
        if ($this->gate->isSensitiveContext((string) $target->body)) {
            return $this->log($persona, 'reply', AiAction::SKIPPED, 'sensitive_context', target: $target);
        }

        // The post that started the thread, so a reply deep in a thread still knows what it is about.
        $thread = $target->root_id ? Post::query()->whereNotNull('body')->find($target->root_id) : null;

        if ($thread && $this->gate->isSensitiveContext((string) $thread->body)) {
            return $this->log($persona, 'reply', AiAction::SKIPPED, 'sensitive_context', target: $target);
        }

        $interest = $persona->ai_profile['primary_interest'] ?? 'business-economics';
        // A question gets an answer; anything else, whatever fits the profile's outlook.
        $move = str_contains((string) $target->body, '?') ? 'answer' : Behaviour::replyMove($persona);

        // With a member, another angle is offered kindly, never as an argument.
        if (! $target->is_ai && $move === 'pushback') {
            $move = 'add';
        }

        return $this->write($persona, 'reply', new GenerationRequest($persona, $interest, replyTo: $target, move: $move, thread: $thread));
    }

    public function like(User $persona): AiAction
    {
        $fresh = fn (int $hours) => $this->candidates($persona, $hours)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('likes')
                ->whereColumn('likes.post_id', 'posts.id')->where('likes.user_id', $persona->id));

        // People's posts first, so members are noticed even when AI posts
        // far outnumber theirs. The cap keeps one post from being swamped.
        $target = $fresh(48)
            ->where('posts.is_ai', false)
            ->whereRaw(
                '(select count(*) from likes join users as liker on liker.id = likes.user_id where likes.post_id = posts.id and liker.is_ai) < ?',
                [(int) config('ai.planner.max_ai_likes_per_post')]
            )
            ->inRandomOrder()
            ->first()
            ?? $fresh(24)->inRandomOrder()->first();

        if (! $target) {
            return $this->log($persona, 'like', AiAction::SKIPPED, 'nothing_to_do');
        }

        $this->engagement->like($persona, $target);

        return $this->log($persona, 'like', AiAction::PUBLISHED, target: $target);
    }

    public function repost(User $persona): AiAction
    {
        $fresh = fn (int $hours) => $this->candidates($persona, $hours)
            ->whereNull('posts.reply_to_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('posts as mine')
                ->whereColumn('mine.repost_of_id', 'posts.id')->where('mine.user_id', $persona->id));

        // People's posts first. Picking at random among everything meant a
        // member's post was almost never chosen, AI posts being so many more.
        $target = $fresh(48)
            ->where('posts.is_ai', false)
            ->whereRaw(
                '(select count(*) from posts as ai_reposts where ai_reposts.repost_of_id = posts.id and ai_reposts.is_ai and ai_reposts.deleted_at is null) < ?',
                [(int) config('ai.planner.max_ai_reposts_per_post')]
            )
            ->inRandomOrder()
            ->first();

        // Someone in distress should not have their post passed around by software.
        if ($target && $this->gate->isSensitiveContext((string) $target->body)) {
            $target = null;
        }

        $target ??= $fresh(12)->where('posts.is_ai', true)->inRandomOrder()->first();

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
            ->where(fn ($q) => $q->whereIn('users.id', $this->sharedInterestUserIds($persona))
                ->orWhere(fn ($q) => $q->where('users.is_ai', false)->whereNotExists(fn ($q) => $q->selectRaw('1')
                    ->from('interest_user')->whereColumn('interest_user.user_id', 'users.id'))))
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
    /**
     * Pictures or a short video to show with a fresh post. Replies carry
     * none. A news post shows its own headline picture; otherwise a picture
     * (or, less often, a short video) matched to the topic is attached some
     * of the time, when a media provider is set up.
     *
     * @return list<\App\Models\Media>
     */
    private function mediaFor(GenerationRequest $request): array
    {
        if (! config('xclone.media_enabled') || $request->replyTo !== null || $request->message !== null) {
            return [];
        }

        // A news post shows its picture in the link card; a market post shows
        // a data card. Neither carries a separate picture.
        if ($request->event !== null) {
            return [];
        }

        if (! $this->media->enabled()) {
            return [];
        }

        $video = (int) $this->settings->get('ai.media.video_chance');
        $image = (int) $this->settings->get('ai.media.image_chance');

        $roll = random_int(1, 100);
        if ($roll <= $video) {
            return array_values(array_filter([$this->media->videoFor($request->interest)]));
        }
        if ($roll <= $video + $image) {
            return array_values(array_filter([$this->media->imageFor($request->interest)]));
        }

        return [];
    }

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

        $result = $this->tidied($result);

        $usage = [
            'model' => $result->model,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'cache_read_tokens' => $result->cacheReadTokens,
            'cost_usd' => $this->governor->costOf($result),
            'own_key' => $ownKey,
        ];

        // A draft that reads as written by a company or a machine is written
        // once more, with a note on what gave it away. If the second try has
        // the same problem, nothing is posted.
        if ($tell = StyleCheck::tell($result->text, $persona)) {
            try {
                $result = $generator->generate($request->again($tell));
            } catch (GenerationFailed $e) {
                report($e);

                return $this->log($persona, $type, AiAction::FAILED, 'provider_error', event: $request->event, target: $request->replyTo, usage: $usage);
            }

            $result = $this->tidied($result);

            $usage['input_tokens'] += $result->inputTokens;
            $usage['output_tokens'] += $result->outputTokens;
            $usage['cache_read_tokens'] += $result->cacheReadTokens;
            $usage['cost_usd'] += $this->governor->costOf($result);

            if (StyleCheck::tell($result->text, $persona)) {
                return $this->log($persona, $type, AiAction::BLOCKED, 'sounds_written', event: $request->event, target: $request->replyTo, usage: $usage);
            }
        }

        // A profile does not speak about the business, for or against.
        if (AboutTheBusiness::namesIt($result->text, $persona->network_id)) {
            return $this->log($persona, $type, AiAction::BLOCKED, 'names_the_business', event: $request->event, target: $request->replyTo, usage: $usage);
        }

        // Nor about money it never made, or promises nobody can keep.
        if (MoneyClaims::tell($result->text) !== null) {
            return $this->log($persona, $type, AiAction::BLOCKED, 'money_claim', event: $request->event, target: $request->replyTo, usage: $usage);
        }

        $verdict = $this->gate->check($result->text, $persona);

        if (! $verdict->allowed) {
            // Paid for, but never shown to anyone.
            return $this->log($persona, $type, AiAction::BLOCKED, $verdict->reason, event: $request->event, target: $request->replyTo, usage: $usage);
        }

        try {
            $post = $this->publisher->publish($persona, trim($result->text), $request->replyTo, 'everyone', $request->event, $this->mediaFor($request));
        } catch (Throwable $e) {
            report($e);

            return $this->log($persona, $type, AiAction::FAILED, 'publish_error', event: $request->event, target: $request->replyTo, usage: $usage);
        }

        return $this->log($persona, $type, AiAction::PUBLISHED, event: $request->event, target: $request->replyTo, post: $post, usage: $usage);
    }

    /**
     * Keeps automated profiles out of posts about the business running the
     * network: any post naming it, and members' questions about trust,
     * withdrawals and refunds. A profile has never been a customer, so it has
     * nothing true to add, whether kind or unkind.
     */
    private function leaveBusinessQuestions($query, User $persona): void
    {
        $about = function (string $post) use ($persona): array {
            $names = AboutTheBusiness::names($persona->network_id);
            $sql = "(not {$post}.is_ai and coalesce({$post}.body, '') ~* ?)";
            $bindings = [AboutTheBusiness::forPostgres(AboutTheBusiness::trustWords())];

            if ($names !== null) {
                $sql = "({$sql} or coalesce({$post}.body, '') ~* ?)";
                $bindings[] = AboutTheBusiness::forPostgres($names);
            }

            return [$sql, $bindings];
        };

        [$own, $ownBindings] = $about('posts');
        [$root, $rootBindings] = $about('started');

        $query->whereRaw("not {$own}", $ownBindings)
            ->whereRaw("not exists (select 1 from posts as started where started.id = posts.root_id and {$root})", $rootBindings);
    }

    /**
     * The draft with its line breaks put in order: no stray spaces at the
     * ends of lines, never more than one blank line, and no wrapping quotes.
     */
    private function tidied(GenerationResult $result): GenerationResult
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($result->text));
        $text = preg_replace(['/[ \t]+\n/', '/\n{3,}/', '/^[ \t]+/m'], ["\n", "\n\n", ''], $text) ?? $text;

        return new GenerationResult($text, $result->model, $result->inputTokens, $result->outputTokens, $result->cacheReadTokens);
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
            ->where(fn ($q) => $q->whereIn('posts.user_id', $this->sharedInterestUserIds($persona))
                // A person who never chose topics (an invited administrator,
                // someone who skipped that step) shares none with any AI
                // account, and would be ignored by all of them for ever.
                ->orWhere(fn ($q) => $q->where('posts.is_ai', false)->whereNotExists(fn ($q) => $q->selectRaw('1')
                    ->from('interest_user')->whereColumn('interest_user.user_id', 'posts.user_id'))));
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
