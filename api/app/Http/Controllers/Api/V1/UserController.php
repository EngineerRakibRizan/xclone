<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserResource;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function show(Request $request, string $username): UserResource
    {
        $user = User::query()
            ->active()
            ->withViewerState($request->user())
            ->whereRaw('lower(username) = ?', [mb_strtolower($username)])
            ->firstOrFail();

        return new UserResource($user);
    }

    public function posts(Request $request, string $username): AnonymousResourceCollection
    {
        $user = $this->resolve($username);
        $tab = $request->query('tab', 'posts');

        $query = Post::query()->forDisplay($request->user());

        if ($tab === 'likes') {
            $query->whereIn('posts.id', DB::table('likes')->select('post_id')->where('user_id', $user->id));
        } elseif ($tab === 'replies') {
            $query->where('posts.user_id', $user->id)->whereNotNull('reply_to_id');
        } else {
            $query->where('posts.user_id', $user->id)->whereNull('reply_to_id');
        }

        return PostResource::collection($query->orderByDesc('posts.id')->cursorPaginate(20));
    }

    public function followers(Request $request, string $username): AnonymousResourceCollection
    {
        $user = $this->resolve($username);

        return UserResource::collection(
            $user->followers()->active()->withViewerState($request->user())
                ->orderByDesc('follows.created_at')->simplePaginate(30)
        );
    }

    public function following(Request $request, string $username): AnonymousResourceCollection
    {
        $user = $this->resolve($username);

        return UserResource::collection(
            $user->following()->active()->withViewerState($request->user())
                ->orderByDesc('follows.created_at')->simplePaginate(30)
        );
    }

    public function follow(Request $request, string $username): JsonResponse
    {
        $target = $this->resolve($username);
        $viewer = $request->user();

        if ($target->id === $viewer->id) {
            return response()->json(['message' => 'You can\'t follow yourself.'], 422);
        }

        DB::transaction(function () use ($viewer, $target) {
            $inserted = DB::table('follows')->insertOrIgnore([
                'follower_id' => $viewer->id,
                'followed_id' => $target->id,
                'created_at' => now(),
            ]);

            if ($inserted) {
                $counts = ['followers_count' => DB::raw('followers_count + 1')];
                if (! $viewer->is_ai) {
                    $counts['human_followers_count'] = DB::raw('human_followers_count + 1');
                }
                DB::table('users')->where('id', $target->id)->update($counts);
                DB::table('users')->where('id', $viewer->id)->increment('following_count');
            }
        });

        return $this->followState($target, true);
    }

    public function unfollow(Request $request, string $username): JsonResponse
    {
        $target = $this->resolve($username);
        $viewer = $request->user();

        DB::transaction(function () use ($viewer, $target) {
            $deleted = DB::table('follows')
                ->where('follower_id', $viewer->id)
                ->where('followed_id', $target->id)
                ->delete();

            if ($deleted) {
                $counts = ['followers_count' => DB::raw('GREATEST(followers_count - 1, 0)')];
                if (! $viewer->is_ai) {
                    $counts['human_followers_count'] = DB::raw('GREATEST(human_followers_count - 1, 0)');
                }
                DB::table('users')->where('id', $target->id)->update($counts);
                DB::table('users')->where('id', $viewer->id)
                    ->update(['following_count' => DB::raw('GREATEST(following_count - 1, 0)')]);
            }
        });

        return $this->followState($target, false);
    }

    private function followState(User $target, bool $following): JsonResponse
    {
        $target->refresh();

        return response()->json([
            'following' => $following,
            'followers_count' => (int) $target->followers_count,
            'human_followers_count' => (int) $target->human_followers_count,
        ]);
    }

    private function resolve(string $username): User
    {
        return User::query()->active()
            ->whereRaw('lower(username) = ?', [mb_strtolower($username)])
            ->firstOrFail();
    }
}
