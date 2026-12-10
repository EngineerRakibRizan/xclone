<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserResource;
use App\Models\Interest;
use App\Models\Post;
use App\Models\User;
use App\Tenancy\CurrentNetwork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class DiscoverController extends Controller
{
    public function interests(): JsonResponse
    {
        return response()->json([
            'data' => Interest::query()->orderBy('position')->get(['slug', 'name']),
        ]);
    }

    /**
     * Accounts the viewer doesn't follow yet. Accounts that share one of the
     * viewer's interests come first, then the most followed.
     */
    public function suggestions(Request $request): AnonymousResourceCollection
    {
        $viewer = $request->user();
        $limit = min(max((int) $request->query('limit', 5), 1), 30);

        $query = User::query()
            ->active()
            ->withViewerState($viewer)
            ->where('users.id', '!=', $viewer->id)
            ->where('users.is_hidden', false)
            ->whereNotIn('users.id', DB::table('follows')->select('followed_id')->where('follower_id', $viewer->id))
            ->selectSub(
                DB::table('interest_user as theirs')
                    ->join('interest_user as mine', 'mine.interest_id', '=', 'theirs.interest_id')
                    ->whereColumn('theirs.user_id', 'users.id')
                    ->where('mine.user_id', $viewer->id)
                    ->selectRaw('count(*)'),
                'shared_interests'
            );

        if ($request->boolean('people_only')) {
            $query->where('users.is_ai', false);
        }

        return UserResource::collection(
            $query->orderByDesc('shared_interests')
                ->orderByDesc('users.followers_count')
                ->orderBy('users.id')
                ->limit($limit)
                ->get()
        );
    }

    /**
     * Most used hashtags in the last 48 hours, with how many of those posts
     * came from people and how many from AI accounts.
     */
    public function trends(CurrentNetwork $current): JsonResponse
    {
        $rows = DB::table('hashtag_post')
            ->join('hashtags', 'hashtags.id', '=', 'hashtag_post.hashtag_id')
            ->join('posts', 'posts.id', '=', 'hashtag_post.post_id')
            ->whereNull('posts.deleted_at')
            // Shared AI posts plus this network's own posts.
            ->where(fn ($q) => $q->whereNull('posts.network_id')->orWhere('posts.network_id', $current->id()))
            ->where('hashtag_post.created_at', '>=', now()->subHours(48))
            ->groupBy('hashtags.tag')
            ->selectRaw('hashtags.tag as tag')
            ->selectRaw('count(*) as posts_count')
            ->selectRaw('sum(case when posts.is_ai then 0 else 1 end) as people_posts_count')
            ->orderByDesc('posts_count')
            ->orderBy('tag')
            ->limit(10)
            ->get();

        return response()->json([
            'data' => $rows->map(fn ($row) => [
                'tag' => $row->tag,
                'posts_count' => (int) $row->posts_count,
                'people_posts_count' => (int) $row->people_posts_count,
                'ai_posts_count' => (int) $row->posts_count - (int) $row->people_posts_count,
            ]),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:80'],
        ], [
            'q.min' => 'Type at least 2 characters to search.',
        ]);

        $term = ltrim(trim($data['q']), '@');
        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $viewer = $request->user();

        $users = User::query()
            ->active()
            ->withViewerState($viewer)
            ->where('users.is_hidden', false)
            ->where(function ($q) use ($like) {
                $q->whereRaw('lower(username) like ?', [$like])
                    ->orWhereRaw('lower(name) like ?', [$like]);
            })
            ->orderByDesc('followers_count')
            ->limit(8)
            ->get();

        $posts = Post::query()
            ->forDisplay($viewer)
            ->whereNull('posts.repost_of_id')
            ->whereRaw('lower(posts.body) like ?', [$like])
            ->orderByDesc('posts.id')
            ->limit(30)
            ->get();

        return response()->json([
            'users' => UserResource::collection($users),
            'posts' => PostResource::collection($posts),
        ]);
    }
}
