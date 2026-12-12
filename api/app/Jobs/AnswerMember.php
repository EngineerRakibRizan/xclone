<?php

namespace App\Jobs;

use App\Ai\Cost\CostGovernor;
use App\Ai\MemberReplies;
use App\Ai\PersonaActions;
use App\Models\AiAction;
use App\Models\Interest;
use App\Models\Network;
use App\Models\Post;
use App\Models\User;
use App\Platform\Settings;
use App\Tenancy\CurrentNetwork;
use App\Tenancy\NetworkScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Makes sure a member's post gets its first reply within the time the
 * network has set, instead of waiting for a profile to happen by. Later
 * replies, up to the network's limit, come in the ordinary way.
 */
class AnswerMember implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    /** Profiles tried before giving up; the ordinary rounds may still answer. */
    private const ATTEMPTS = 4;

    public function __construct(public int $postId)
    {
        $this->onQueue('ai');
    }

    /** Queues the job to run somewhere inside the network's time window. */
    public static function schedule(Post $post): void
    {
        $within = MemberReplies::for($post->network_id)['first_within'] * 60;

        self::dispatch($post->id)->delay(now()->addSeconds(random_int((int) max(20, $within / 3), $within)));
    }

    public function handle(PersonaActions $actions, CostGovernor $governor): void
    {
        $post = Post::query()->withoutGlobalScope(NetworkScope::class)->find($this->postId);
        $author = $post ? User::query()->withoutGlobalScope(NetworkScope::class)->find($post->user_id) : null;
        $network = $post?->network_id ? Network::query()->withoutGlobalScope(NetworkScope::class)->find($post->network_id) : null;

        if (! $post || ! $author || ! $network || $author->is_ai || $author->is_official || $author->is_hidden || $author->role !== 'user'
            || $network->status !== Network::ACTIVE || ! app(Settings::class)->engineEnabled()
            || ! MemberReplies::answers($network->id, (string) $post->body)) {
            return;
        }

        // Already answered by a profile: the job is done.
        if (Post::query()->withoutGlobalScope(NetworkScope::class)->where('reply_to_id', $post->id)->where('is_ai', true)->exists()) {
            return;
        }

        if (! $governor->hasBudget() && ! $network->usesOwnAiKey()) {
            return;
        }

        $profiles = User::query()->withoutGlobalScope(NetworkScope::class)
            ->where('is_ai', true)->where('ai_paused', false)->whereNull('suspended_at')
            ->where(fn ($q) => $q->whereNull('network_id')->orWhere('network_id', $network->id))
            ->whereRaw("coalesce(ai_profile->>'primary_interest', '') <> ?", [Interest::POLITICS])
            ->inRandomOrder()->limit(self::ATTEMPTS)->get();

        foreach ($profiles as $profile) {
            $done = app(CurrentNetwork::class)->run(
                $profile->network_id ? $network : null,
                fn () => $actions->reply($profile, $post)
            );

            // Anything but "nothing to answer here" means this post was handled.
            if ($done->status === AiAction::PUBLISHED || ! in_array($done->reason, ['nothing_to_do', 'duplicate', 'sounds_written'], true)) {
                return;
            }
        }
    }
}
