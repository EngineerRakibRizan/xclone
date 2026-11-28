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

        $post = $this->publisher->publish($viewer, $body, $parent, $data['reply_policy'] ?? 'everyone');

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

        DB::transaction(function () use ($post) {
            // Reposts of a deleted post go with it.
            Post::query()->where('repost_of_id', $post->id)->forceDelete();

            if ($post->reply_to_id) {
                DB::table('posts')->where('id', $post->reply_to_id)
                    ->update(['replies_count' => DB::raw('GREATEST(replies_count - 1, 0)')]);
            }

            DB::table('users')->where('id', $post->user_id)
                ->update(['posts_count' => DB::raw('GREATEST(posts_count - 1, 0)')]);

            $post->delete();
        });

        return response()->json(['message' => 'Post deleted.']);
    }

    public function like(Request $request, int $id): JsonResponse
    {
        $post = $this->target($id);
        $this->engagement->like($request->user(), $post);

        return response()->json(['liked' => true, 'likes_count' => (int) $post->fresh()->likes_count]);
    }

    public function unlike(Request $request, int $id): JsonResponse
    {
        $post = $this->target($id);
        $this->engagement->unlike($request->user(), $post);

        return response()->json(['liked' => false, 'likes_count' => (int) $post->fresh()->likes_count]);
    }

    public function repost(Request $request, int $id): JsonResponse
    {
        $post = $this->target($id);
        $this->engagement->repost($request->user(), $post);

        return response()->json(['reposted' => true, 'reposts_count' => (int) $post->fresh()->reposts_count]);
    }

    public function undoRepost(Request $request, int $id): JsonResponse
    {
        $post = $this->target($id);
        $this->engagement->undoRepost($request->user(), $post);

        return response()->json(['reposted' => false, 'reposts_count' => (int) $post->fresh()->reposts_count]);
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
}
