<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Social\Engagement;
use App\Ai\MemberReplies;
use App\Jobs\AnswerMember;
use App\Networks\AboutTheBusiness;
use App\Social\PostPublisher;
use App\Tenancy\CurrentNetwork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PostController extends Controller
{
    public function __construct(private PostPublisher $publisher, private Engagement $engagement) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.config('xclone.post_max_length')],
            'reply_to_id' => ['nullable', 'integer'],
            'reply_policy' => ['nullable', Rule::in(Post::REPLY_POLICIES)],
            'media_ids' => ['nullable', 'array', 'max:4'],
            'media_ids.*' => ['integer'],
        ], [
            'body.required' => 'Write something before posting.',
            'body.max' => 'Posts can be up to '.config('xclone.post_max_length').' characters.',
        ]);

        $body = trim($data['body']);
        if ($body === '') {
            return response()->json(['message' => 'Write something before posting.'], 422);
        }

        $viewer = $request->user();
        $parent = null;

        if (! empty($data['reply_to_id'])) {
            $parent = Post::query()->whereNull('repost_of_id')->find($data['reply_to_id']);

            if (! $parent) {
                return response()->json(['message' => 'That post is no longer available.'], 404);
            }

            if (! $parent->canBeRepliedToBy($viewer)) {
                return response()->json(['message' => 'The author has limited who can reply to this post.'], 403);
            }
        }

        // Only the member's own freshly uploaded pictures may be attached, and
        // never on a reply (replies stay text, like the automated ones).
        $media = [];
        if (config('xclone.media_enabled') && ! $parent && ! empty($data['media_ids'])) {
            $media = \App\Models\Media::query()
                ->where('source', 'upload')
                ->whereIn('id', $data['media_ids'])
                ->get()
                ->sortBy(fn ($m) => array_search($m->id, $data['media_ids']))
                ->values()
                ->all();
        }

        $post = $this->publisher->publish($viewer, $body, $parent, $data['reply_policy'] ?? 'everyone', null, $media);

        // A member's post gets its first reply within the time the network has set.
        if ($viewer->role === 'user' && ! $viewer->is_official && ! $viewer->is_hidden && $post->reply_policy === 'everyone'
            && MemberReplies::answers($post->network_id, $body) && ! AboutTheBusiness::isForTheTeam($body, $post->network_id)) {
            AnswerMember::schedule($post);
        }

        return (new PostResource($this->find($request, $post->id)))
            ->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $post = $this->find($request, $id);

        // Walk up the reply chain so the client can show the conversation.
        $ancestors = [];
        $cursor = $post;
        while ($cursor->reply_to_id && count($ancestors) < 10) {
            $cursor = Post::query()->forDisplay($request->user())->find($cursor->reply_to_id);
            if (! $cursor) {
                break;
            }
            array_unshift($ancestors, $cursor);
        }

        return response()->json([
            'data' => new PostResource($post),
            'ancestors' => PostResource::collection($ancestors),
        ]);
    }

    public function replies(Request $request, int $id): AnonymousResourceCollection
    {
        Post::query()->findOrFail($id);

        return PostResource::collection(
            Post::query()->forDisplay($request->user())
                ->where('reply_to_id', $id)
                ->orderBy('posts.id')
                ->cursorPaginate(20)
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $post = Post::query()->findOrFail($id);

        if ($post->user_id !== $request->user()->id) {
            return response()->json(['message' => 'You can only delete your own posts.'], 403);
        }

        $this->publisher->delete($post);

        return response()->json(['message' => 'Post deleted.']);
    }

    public function like(Request $request, int $id): JsonResponse
    {
        $post = $this->target($id);
        $this->engagement->like($request->user(), $post);

        return response()->json(['liked' => true, 'likes_count' => $this->fresh($post)->displayLikes()]);
    }

    public function unlike(Request $request, int $id): JsonResponse
    {
        $post = $this->target($id);
        $this->engagement->unlike($request->user(), $post);

        return response()->json(['liked' => false, 'likes_count' => $this->fresh($post)->displayLikes()]);
    }

    public function repost(Request $request, int $id): JsonResponse
    {
        $post = $this->target($id);
        $this->engagement->repost($request->user(), $post);

        return response()->json(['reposted' => true, 'reposts_count' => $this->fresh($post)->displayReposts()]);
    }

    public function undoRepost(Request $request, int $id): JsonResponse
    {
        $post = $this->target($id);
        $this->engagement->undoRepost($request->user(), $post);

        return response()->json(['reposted' => false, 'reposts_count' => $this->fresh($post)->displayReposts()]);
    }

    /** Saves a post to the member's private list. */
    public function bookmark(Request $request, int $id): JsonResponse
    {
        $post = $this->target($id);

        DB::table('bookmarks')->insertOrIgnore([
            'user_id' => $request->user()->id,
            'post_id' => $post->id,
            'created_at' => now(),
        ]);

        return response()->json(['bookmarked' => true]);
    }

    public function removeBookmark(Request $request, int $id): JsonResponse
    {
        $post = $this->target($id);
        DB::table('bookmarks')->where('user_id', $request->user()->id)->where('post_id', $post->id)->delete();

        return response()->json(['bookmarked' => false]);
    }

    /** The member's saved posts, most recently saved first. */
    public function bookmarks(Request $request): AnonymousResourceCollection
    {
        $viewer = $request->user();
        $before = (int) $request->query('cursor', 0);

        $saved = DB::table('bookmarks')
            ->join('posts', 'posts.id', '=', 'bookmarks.post_id')
            ->whereNull('posts.deleted_at')
            ->where('bookmarks.user_id', $viewer->id)
            ->when($before > 0, fn ($q) => $q->where('bookmarks.id', '<', $before))
            ->orderByDesc('bookmarks.id')
            ->limit(21)
            ->get(['bookmarks.id', 'bookmarks.post_id']);

        $page = $saved->take(20);
        $posts = Post::query()->forDisplay($viewer)->whereIn('posts.id', $page->pluck('post_id'))->get()->keyBy('id');

        return PostResource::collection($page->map(fn ($row) => $posts->get($row->post_id))->filter()->values())
            ->additional(['meta' => ['next_cursor' => $saved->count() > 20 ? (string) $page->last()->id : null]]);
    }

    /**
     * Posts the member has just had on screen. Each counts once per member
     * in any half hour, so scrolling back and forth does not inflate it.
     */
    public function views(Request $request, CurrentNetwork $current): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:60'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $viewer = $request->user();
        $networkId = $current->id();

        // The platform owner looking in is not a member reading.
        if ($networkId === null || $viewer->is_hidden) {
            return response()->json(['counted' => 0]);
        }

        // A repost row shows the original, so the original is what was seen.
        $seen = Post::query()->whereIn('id', array_unique($data['ids']))->get(['id', 'repost_of_id', 'user_id'])
            ->reject(fn (Post $post) => $post->repost_of_id === null && $post->user_id === $viewer->id)
            ->map(fn (Post $post) => $post->repost_of_id ?? $post->id)
            ->unique()
            ->filter(fn (int $id) => Cache::add("seen:{$viewer->id}:{$id}", 1, now()->addMinutes(30)))
            ->values();

        if ($seen->isNotEmpty()) {
            DB::statement(
                'insert into post_view_counts (post_id, network_id, views_count) values '
                .$seen->map(fn () => '(?, ?, 1)')->implode(', ')
                .' on conflict (post_id, network_id) do update set views_count = post_view_counts.views_count + 1',
                $seen->flatMap(fn (int $id) => [$id, $networkId])->all()
            );
        }

        return response()->json(['counted' => $seen->count()]);
    }

    /** Reload a post with this network's own counts added. */
    private function fresh(Post $post): Post
    {
        return Post::query()->withNetworkStats()->findOrFail($post->id);
    }

    private function find(Request $request, int $id): Post
    {
        return Post::query()->forDisplay($request->user())->findOrFail($id);
    }

    /** Likes and reposts always target an original post, never a repost row. */
    private function target(int $id): Post
    {
        $post = Post::query()->findOrFail($id);

        return $post->repost_of_id ? Post::query()->findOrFail($post->repost_of_id) : $post;
    }

    /** A member tells the business's staff that a post should not be here. */
    public function report(Request $request, int $id): JsonResponse
    {
        $viewer = $request->user();
        $post = $this->find($request, $id);

        if ($post->user_id === $viewer->id) {
            return response()->json(['message' => 'This is your own post. You can delete it instead.'], 422);
        }

        $data = $request->validate([
            'reason' => ['required', Rule::in(\App\Models\Report::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        \App\Models\Report::query()->firstOrCreate(
            ['post_id' => $post->id, 'reporter_id' => $viewer->id],
            ['network_id' => $viewer->network_id, 'reason' => $data['reason'], 'note' => $data['note'] ?? null],
        );

        return response()->json(['message' => 'Thanks. The team will take a look.'], 201);
    }
}
