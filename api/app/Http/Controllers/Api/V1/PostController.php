<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Social\Engagement;
use App\Social\PostPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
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
