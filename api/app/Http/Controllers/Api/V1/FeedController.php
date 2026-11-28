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
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $viewer = $request->user();

        $query = Post::query()
            ->forDisplay($viewer)
            ->whereNull('posts.reply_to_id');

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

        return PostResource::collection($query->orderByDesc('posts.id')->cursorPaginate(20));
    }
}
