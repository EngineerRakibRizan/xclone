<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserResource;
use App\Models\Post;
use App\Models\User;
use App\Social\Engagement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function __construct(private Engagement $engagement) {}

    public function show(Request $request, string $username): UserResource
    {
        $user = User::query()
            ->active()
            ->withViewerState($request->user())
            ->withNetworkStats()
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

        $this->engagement->follow($viewer, $target);

        return $this->followState($target, true);
    }

    public function unfollow(Request $request, string $username): JsonResponse
    {
        $target = $this->resolve($username);

        $this->engagement->unfollow($request->user(), $target);

        return $this->followState($target, false);
    }

    private function followState(User $target, bool $following): JsonResponse
    {
        $target = User::query()->withNetworkStats()->findOrFail($target->id);

        return response()->json([
            'following' => $following,
            'followers_count' => $target->displayFollowers(),
            'human_followers_count' => $target->displayHumanFollowers(),
        ]);
    }

    private function resolve(string $username): User
    {
        return User::query()->active()
            ->whereRaw('lower(username) = ?', [mb_strtolower($username)])
            ->firstOrFail();
    }
}
