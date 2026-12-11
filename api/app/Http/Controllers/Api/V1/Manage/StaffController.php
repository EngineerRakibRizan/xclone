<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Networks\AboutTheBusiness;
use App\Networks\OfficialAccount;
use App\Social\PostPublisher;
use App\Tenancy\CurrentNetwork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What a business's team does day to day in its own network: see what
 * members write, publish and answer as the business, pin an announcement,
 * and settle reports. Open to the network's administrators and operators.
 *
 * Every query here is limited to the current network, and the database
 * enforces the same limit by itself, so one business can never read or
 * change another's.
 */
class StaffController extends Controller
{
    public function __construct(private CurrentNetwork $current, private PostPublisher $publisher) {}

    private function official(): User
    {
        return OfficialAccount::for($this->current->get());
    }

    /** What members themselves wrote here: not automated profiles, not the business's own account. */
    private function memberPosts()
    {
        return Post::query()
            ->join('users as authors', 'authors.id', '=', 'posts.user_id')
            ->where('posts.network_id', $this->current->id())
            ->where('posts.is_ai', false)
            ->where('authors.is_official', false)
            ->whereNull('posts.repost_of_id')
            ->select('posts.*');
    }

    /**
     * Members' posts that are about the business itself (they name it, or ask
     * about trust, withdrawals or refunds) and that nobody on the team has
     * answered yet. Automated profiles stay out of these, so until the team
     * replies the member has heard from no one.
     */
    private function waitingForTheTeam()
    {
        $names = AboutTheBusiness::names($this->current->id());
        $pattern = AboutTheBusiness::forPostgres(AboutTheBusiness::trustWords().($names !== null ? '|'.$names : ''));

        return $this->memberPosts()
            ->where('authors.role', 'user')
            ->where('posts.created_at', '>', now()->subDays(14))
            ->whereRaw("coalesce(posts.body, '') ~* ?", [$pattern])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('posts as answers')
                ->join('users as answerers', 'answerers.id', '=', 'answers.user_id')
                ->whereColumn('answers.reply_to_id', 'posts.id')->whereNull('answers.deleted_at')
                ->where(fn ($who) => $who->where('answerers.is_official', true)->orWhereIn('answerers.role', ['network_admin', 'operator'])));
    }

    /** @return array{posts: int, replies: int, members: int, messages: int, reports: int, questions: int} */
    private function counts(User $staff): array
    {
        $id = $this->current->id();
        $since = $staff->staff_seen_at ?? $staff->created_at ?? now()->subDay();
        $fresh = fn () => $this->memberPosts()->where('posts.user_id', '!=', $staff->id)->where('posts.created_at', '>', $since);

        return [
            'posts' => $fresh()->whereNull('posts.reply_to_id')->count(),
            'replies' => $fresh()->whereNotNull('posts.reply_to_id')->count(),
            'members' => User::query()->people()->where('network_id', $id)->where('created_at', '>', $since)->count(),
            // Waiting for an answer from the team, whoever they wrote to.
            'messages' => Conversation::query()->where('network_id', $id)->whereNotNull('persona_id')->whereNotNull('waiting_since')->count(),
            'reports' => (int) DB::table('reports')->where('network_id', $id)->where('status', Report::OPEN)->distinct()->count('post_id'),
            'questions' => $this->waitingForTheTeam()->count(),
        ];
    }

    /** The numbers beside the dashboard's menu entries. */
    public function badges(Request $request): JsonResponse
    {
        $counts = $this->counts($request->user());

        return response()->json(['data' => [
            'activity' => $counts['posts'] + $counts['replies'] + $counts['members'] + $counts['questions'],
            'messages' => $counts['messages'],
            'reports' => $counts['reports'],
        ]]);
    }

    /** Everything that happened lately, newest first, with what is new since the last look. */
    public function activity(Request $request): JsonResponse
    {
        $staff = $request->user();
        $id = $this->current->id();
        $since = $staff->staff_seen_at ?? $staff->created_at ?? now()->subDay();
        $person = fn (?User $user) => $user ? ['name' => $user->name, 'username' => $user->username, 'avatar_url' => $user->avatarUrl()] : null;

        $items = collect();
        $waiting = $this->waitingForTheTeam()->with(['user', 'replyTo.user'])->orderByDesc('posts.id')->limit(20)->get();

        foreach ($waiting->concat($this->memberPosts()->with(['user', 'replyTo.user'])->orderByDesc('posts.id')->limit(40)->get())->unique('id') as $post) {
            $items->push([
                'type' => $post->reply_to_id ? 'reply' : 'post',
                // About the business, and not yet answered by anyone on the team.
                'for_team' => $waiting->contains('id', $post->id),
                'key' => 'post-'.$post->id,
                'at' => $post->created_at,
                'who' => $person($post->user),
                'text' => Str::limit((string) $post->body, 200),
                'to' => $post->reply_to_id ? $post->replyTo?->user?->username : null,
                'post_id' => $post->id,
            ]);
        }

        foreach (User::query()->people()->where('network_id', $id)->orderByDesc('id')->limit(15)->get() as $member) {
            $items->push(['type' => 'member', 'key' => 'member-'.$member->id, 'at' => $member->created_at, 'who' => $person($member), 'text' => null, 'to' => null, 'post_id' => null]);
        }

        foreach (Conversation::query()->where('network_id', $id)->whereNotNull('persona_id')->whereNotNull('waiting_since')
            ->with(['member', 'persona', 'lastMessage'])->orderByDesc('waiting_since')->limit(15)->get() as $conversation) {
            $items->push([
                'type' => 'message',
                'key' => 'message-'.$conversation->id,
                'at' => $conversation->waiting_since,
                'who' => $person($conversation->member),
                'text' => Str::limit((string) $conversation->lastMessage?->body, 200),
                'to' => $conversation->persona?->username,
                'post_id' => null,
                'conversation_id' => $conversation->id,
            ]);
        }

        foreach (Report::query()->where('network_id', $id)->where('status', Report::OPEN)->with(['reporter', 'post'])->orderByDesc('id')->limit(15)->get() as $report) {
            $items->push([
                'type' => 'report',
                'key' => 'report-'.$report->id,
                'at' => $report->created_at,
                'who' => $person($report->reporter),
                'text' => Str::limit((string) $report->post?->body, 200),
                'to' => null,
                'post_id' => $report->post_id,
                'reason' => $report->reason,
            ]);
        }

        return response()->json(['data' => [
            'counts' => $this->counts($staff),
            'seen_at' => $since->toIso8601String(),
            // What is waiting for the team comes first, then everything by time.
            'items' => $items->sortByDesc(fn (array $item) => [($item['for_team'] ?? false) ? 1 : 0, $item['at']?->getTimestamp() ?? 0])->take(60)->values()->map(fn (array $item) => [
                ...$item,
                'for_team' => $item['for_team'] ?? false,
                // Messages, reports and questions for the team stay "new" until dealt with; the rest until looked at.
                'is_new' => in_array($item['type'], ['message', 'report'], true) || ($item['for_team'] ?? false) || $item['at'] > $since,
                'at' => $item['at']?->toIso8601String(),
            ]),
        ]]);
    }

    /** The member of staff has looked: what is there now is no longer new. */
    public function seen(Request $request): JsonResponse
    {
        $request->user()->forceFill(['staff_seen_at' => now()])->save();

        return response()->json(['data' => ['seen_at' => now()->toIso8601String()]]);
    }

    /** Every post and reply written by members, and by the business itself. */
    public function posts(Request $request): JsonResponse
    {
        $network = $this->current->get();
        $kind = $request->query('kind', 'all');
        $search = trim((string) $request->query('q'));

        $query = Post::query()
            ->where('posts.network_id', $network->id)
            ->where('posts.is_ai', false)
            ->whereNull('posts.repost_of_id')
            ->with('user')
            ->when($search !== '', fn ($q) => $q->where('posts.body', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->when($kind === 'posts', fn ($q) => $q->whereNull('posts.reply_to_id'))
            ->when($kind === 'replies', fn ($q) => $q->whereNotNull('posts.reply_to_id'))
            ->when($kind === 'business', fn ($q) => $q->where('posts.user_id', $this->official()->id))
            ->when($kind === 'reported', fn ($q) => $q->whereIn('posts.id', DB::table('reports')->select('post_id')->where('network_id', $network->id)->where('status', Report::OPEN)))
            ->orderByDesc('posts.id');

        $page = $query->paginate(30);
        $reported = DB::table('reports')->where('network_id', $network->id)->where('status', Report::OPEN)
            ->whereIn('post_id', $page->getCollection()->pluck('id'))->selectRaw('post_id, count(*) as n')->groupBy('post_id')->pluck('n', 'post_id');

        return response()->json([
            'data' => $page->getCollection()->map(fn (Post $post) => $this->postRow($post, (int) ($reported[$post->id] ?? 0), $network->pinned_post_id)),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            'business' => self::account($this->official()),
            'pinned_post_id' => $network->pinned_post_id,
        ]);
    }

    /**
     * Publishes as the business: a post, an announcement pinned to the top
     * of everyone's feed, or a reply under someone's post.
     */
    public function publish(Request $request): JsonResponse
    {
        $network = $this->current->get();

        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.config('xclone.post_max_length')],
            'reply_to_id' => ['nullable', 'integer'],
            'pin' => ['sometimes', 'boolean'],
        ]);

        $body = trim($data['body']);
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Write something first.']);
        }

        // Anything this network can see: its own posts and the shared profiles'.
        $parent = empty($data['reply_to_id']) ? null : Post::query()
            ->where(fn ($q) => $q->where('network_id', $network->id)->orWhereNull('network_id'))
            ->whereNotNull('body')->findOrFail($data['reply_to_id']);

        $post = $this->publisher->publish($this->official(), $body, $parent);

        if (! $parent && ($data['pin'] ?? false)) {
            $network->forceFill(['pinned_post_id' => $post->id])->save();
        }

        return response()->json(['data' => $this->postRow($post->load('user'), 0, $network->pinned_post_id)], 201);
    }

    /** Pins one post to the top of the feed, or takes the pin away. */
    public function pin(Request $request): JsonResponse
    {
        $network = $this->current->get();
        $data = $request->validate(['post_id' => ['present', 'nullable', 'integer']]);

        if ($data['post_id'] !== null) {
            Post::query()->where('network_id', $network->id)->whereNull('reply_to_id')->whereNull('repost_of_id')->findOrFail($data['post_id']);
        }

        $network->forceFill(['pinned_post_id' => $data['post_id']])->save();

        return response()->json(['data' => ['pinned_post_id' => $network->pinned_post_id]]);
    }

    /** Removes a post written in this network. Its open reports are settled with it. */
    public function destroyPost(Request $request, int $id): JsonResponse
    {
        $post = Post::query()->where('network_id', $this->current->id())->findOrFail($id);
        $this->remove($post, $request->user());

        return response()->json(['message' => 'Post removed.']);
    }

    private function remove(Post $post, User $staff): void
    {
        $network = $this->current->get();

        if (! $post->trashed()) {
            $this->publisher->delete($post);
        }

        if ($network->pinned_post_id === $post->id) {
            $network->forceFill(['pinned_post_id' => null])->save();
        }

        Report::query()->where('network_id', $network->id)->where('post_id', $post->id)->where('status', Report::OPEN)
            ->update(['status' => Report::REMOVED, 'handled_by' => $staff->id, 'handled_at' => now()]);
    }

    /** Reported posts, one entry per post with everyone's reasons. */
    public function reports(Request $request): JsonResponse
    {
        $id = $this->current->id();
        $open = $request->query('status', 'open') === 'open';

        $reports = Report::query()->where('network_id', $id)
            ->when($open, fn ($q) => $q->where('status', Report::OPEN), fn ($q) => $q->where('status', '!=', Report::OPEN))
            ->with(['reporter', 'post.user'])
            ->orderByDesc('id')->limit(300)->get();

        return response()->json(['data' => $reports->groupBy('post_id')->take(60)->map(function ($group) {
            $post = $group->first()->post;

            return [
                'post' => $post ? [
                    'id' => $post->id,
                    'body' => (string) $post->body,
                    'created_at' => $post->created_at?->toIso8601String(),
                    'removed' => $post->trashed(),
                    // A shared profile's post is seen by every network, so only the platform owner can remove it.
                    'shared' => $post->network_id === null,
                    'author' => $post->user ? self::account($post->user) + ['is_member' => ! $post->user->is_ai && ! $post->user->is_official && $post->user->role === 'user'] : null,
                ] : null,
                'status' => $group->first()->status,
                'count' => $group->count(),
                'latest_at' => $group->max('created_at')?->toIso8601String(),
                'reports' => $group->map(fn (Report $report) => [
                    'id' => $report->id,
                    'reason' => $report->reason,
                    'note' => $report->note,
                    'reporter' => $report->reporter ? ['name' => $report->reporter->name, 'username' => $report->reporter->username] : null,
                    'created_at' => $report->created_at?->toIso8601String(),
                ])->values(),
            ];
        })->values()]);
    }

    /** Settles every open report on one post: nothing wrong, remove it, or remove it and suspend its author. */
    public function settleReports(Request $request, int $postId): JsonResponse
    {
        $network = $this->current->get();
        $staff = $request->user();
        $data = $request->validate(['action' => ['required', Rule::in(['dismiss', 'remove', 'remove_suspend'])]]);

        $open = Report::query()->where('network_id', $network->id)->where('post_id', $postId)->where('status', Report::OPEN);
        abort_unless((clone $open)->exists(), 404);

        $post = Post::query()->withTrashed()->where(fn ($q) => $q->where('network_id', $network->id)->orWhereNull('network_id'))->findOrFail($postId);
        $settled = ['handled_by' => $staff->id, 'handled_at' => now()];

        if ($data['action'] === 'dismiss') {
            $open->update(['status' => Report::DISMISSED] + $settled);

            return response()->json(['data' => ['status' => Report::DISMISSED, 'suspended' => false]]);
        }

        if ($post->network_id === null) {
            // Not this business's to delete: passed to the platform owner.
            $open->update(['status' => Report::ESCALATED] + $settled);

            return response()->json(['data' => ['status' => Report::ESCALATED, 'suspended' => false]]);
        }

        $this->remove($post, $staff);

        $suspended = false;
        if ($data['action'] === 'remove_suspend') {
            // Members only: never a colleague, the business's account or an automated profile.
            $author = User::query()->people()->where('network_id', $network->id)->where('role', 'user')->find($post->user_id);

            if ($author && $author->id !== $staff->id) {
                $author->forceFill(['suspended_at' => $author->suspended_at ?? now()])->save();
                $author->tokens()->delete();
                $suspended = true;
            }
        }

        return response()->json(['data' => ['status' => Report::REMOVED, 'suspended' => $suspended]]);
    }

    /** @return array<string, mixed> */
    private function postRow(Post $post, int $reports, ?int $pinnedId): array
    {
        return [
            'id' => $post->id,
            'body' => (string) $post->body,
            'is_reply' => $post->reply_to_id !== null,
            'reply_to_id' => $post->reply_to_id,
            'created_at' => $post->created_at?->toIso8601String(),
            'likes_count' => (int) $post->likes_count,
            'replies_count' => (int) $post->replies_count,
            'reposts_count' => (int) $post->reposts_count,
            'reports_open' => $reports,
            'pinned' => $pinnedId === $post->id,
            'removed' => $post->trashed(),
            'author' => $post->user ? self::account($post->user) : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function account(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'avatar_url' => $user->avatarUrl(),
            'is_official' => (bool) $user->is_official,
            'is_ai' => (bool) $user->is_ai,
            'role' => $user->role,
            'suspended' => $user->suspended_at !== null,
        ];
    }
}
