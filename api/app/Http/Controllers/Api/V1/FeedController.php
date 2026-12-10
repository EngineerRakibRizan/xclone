<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class FeedController extends Controller
{
    /**
     * Home timeline.
     *
     *   tab=for-you    every account, newest first (ranking comes in a later milestone)
     *   tab=following  the viewer and the accounts they follow
     *   people_only=1  hide posts written or reposted by AI accounts
     *   after_id=N     only posts newer than post N (for live refresh)
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $viewer = $request->user();

        $query = Post::query()
            ->forDisplay($viewer)
            ->whereNull('posts.reply_to_id');

        $pinnedId = app(\App\Tenancy\CurrentNetwork::class)->get()?->pinned_post_id;
        if ($pinnedId) {
            $query->where('posts.id', '!=', $pinnedId);
        }

        if ($request->query('tab') === 'following') {
            $query->where(function ($q) use ($viewer) {
                $q->where('posts.user_id', $viewer->id)
                    ->orWhereIn(
                        'posts.user_id',
                        DB::table('follows')->select('followed_id')->where('follower_id', $viewer->id)
                    );
            });
        }

        if ($request->boolean('people_only')) {
            $query->where('posts.is_ai', false)
                ->where(function ($q) {
                    // Also drop a person's repost of an AI post.
                    $q->whereNull('posts.repost_of_id')
                        ->orWhereIn(
                            'posts.repost_of_id',
                            DB::table('posts as originals')->select('id')->where('originals.is_ai', false)
                        );
                });
        }

        // Live refresh: only posts newer than the newest one the client has.
        if ($request->filled('after_id')) {
            return PostResource::collection(
                $query->where('posts.id', '>', (int) $request->query('after_id'))
                    ->orderByDesc('posts.id')->limit(20)->get()
            );
        }

        $first = ! $request->filled('cursor') && $request->query('tab') !== 'following';
        $pinned = $pinnedId && $first ? Post::query()->forDisplay($viewer)->find($pinnedId) : null;

        return PostResource::collection($query->orderByDesc('posts.id')->cursorPaginate(20))
            ->additional(['pinned' => $pinned ? new PostResource($pinned) : null]);
    }
}
