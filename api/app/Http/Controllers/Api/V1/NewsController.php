<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Event;
use App\Models\Interest;
use App\Models\Post;
use App\Models\User;
use App\Tenancy\CurrentNetwork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Today's News: the headlines people here are talking about most.
 *
 * A story is a headline from the news feed. Its count is the posts written
 * about it plus the replies under them, as this network sees them.
 */
class NewsController extends Controller
{
    /** How far back a story can be and still be listed. */
    private const DAYS = 3;

    /** Topic names by slug. */
    private ?Collection $topics = null;

    public function index(Request $request, CurrentNetwork $current): JsonResponse
    {
        $limit = min(max((int) $request->query('limit', 3), 1), 20);

        // The same for every member of a network, so it is worked out once a minute.
        $stories = Cache::remember('news:'.($current->id() ?? 0).':'.$limit, 60, function () use ($limit) {
            $rows = $this->counted(Event::query())
                ->where('events.kind', Event::NEWS)
                ->where('events.occurred_at', '>=', now()->subDays(self::DAYS))
                ->orderByDesc('posts_count')
                ->orderByDesc('events.occurred_at')
                ->limit($limit * 3)
                ->get()
                ->filter(fn (Event $event) => $event->posts_count > 0)
                ->take($limit)
                ->values();

            return $rows->map(fn (Event $event) => $this->story($event, $this->voices($event->id)))->all();
        });

        return response()->json(['data' => $stories]);
    }

    public function show(int $id): JsonResponse
    {
        $event = $this->counted(Event::query())->where('events.kind', Event::NEWS)->findOrFail($id);

        return response()->json(['data' => $this->story($event, $this->voices($event->id))]);
    }

    /** Posts written about the story, newest first. */
    public function posts(Request $request, int $id): AnonymousResourceCollection
    {
        Event::query()->where('kind', Event::NEWS)->findOrFail($id);

        return PostResource::collection(
            Post::query()->forDisplay($request->user())
                ->where('posts.event_id', $id)
                ->whereNull('posts.reply_to_id')
                ->whereNull('posts.repost_of_id')
                ->orderByDesc('posts.id')
                ->cursorPaginate(20)
        );
    }

    /** Adds how many posts and replies this network can see about each story. */
    private function counted($query)
    {
        return $query->select('events.*')->selectSub(
            DB::table('posts')
                ->whereNull('posts.deleted_at')
                ->whereNull('posts.repost_of_id')
                ->where(fn ($q) => $q->whereColumn('posts.event_id', 'events.id')
                    ->orWhereIn('posts.root_id', DB::table('posts as starters')->select('starters.id')->whereColumn('starters.event_id', 'events.id')))
                ->where(fn ($q) => $q->whereNull('posts.network_id')->orWhere('posts.network_id', app(CurrentNetwork::class)->id()))
                ->selectRaw('count(*)'),
            'posts_count'
        );
    }

    /** Up to three accounts that posted about the story, for the faces next to it. */
    private function voices(int $eventId): Collection
    {
        $ids = DB::table('posts')->where('event_id', $eventId)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('network_id')->orWhere('network_id', app(CurrentNetwork::class)->id()))
            ->orderByDesc('likes_count')->orderBy('id')->limit(12)->pluck('user_id')->unique()->take(3);

        return User::query()->active()->whereIn('id', $ids)->get();
    }

    /** @return array<string, mixed> */
    private function story(Event $event, Collection $voices): array
    {
        $this->topics ??= Interest::query()->pluck('name', 'slug');

        return [
            'id' => $event->id,
            'title' => $event->title,
            'source' => $event->source,
            'url' => $event->url,
            'topic' => $this->topics[$event->interest_slug] ?? null,
            'published_at' => $event->occurred_at->toIso8601String(),
            'posts_count' => (int) $event->posts_count,
            'voices' => $voices->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'is_ai' => (bool) $user->is_ai,
                'is_official' => (bool) $user->is_official,
                'avatar_url' => $user->avatarUrl(),
            ])->values()->all(),
        ];
    }
}
