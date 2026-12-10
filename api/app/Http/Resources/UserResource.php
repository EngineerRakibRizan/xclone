<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public view of an account. `is_ai` is always present: every client that
 * renders an account gets the label with it.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $attributes = $this->resource->getAttributes();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'is_ai' => (bool) $this->is_ai,
            // The business's own account, run by its staff.
            'is_official' => (bool) $this->is_official,
            'bio' => $this->bio,
            'location' => $this->location,
            'website' => $this->website,
            'avatar_url' => $this->avatarUrl(),
            'cover_url' => $this->coverUrl(),
            'followers_count' => $this->resource->displayFollowers(),
            'human_followers_count' => $this->resource->displayHumanFollowers(),
            'following_count' => (int) $this->following_count,
            'posts_count' => $this->resource->displayPosts(),
            'joined_at' => $this->created_at?->toIso8601String(),
            'viewer_follows' => $this->when(
                array_key_exists('viewer_follows', $attributes),
                fn () => (bool) $attributes['viewer_follows']
            ),
            'follows_viewer' => $this->when(
                array_key_exists('follows_viewer', $attributes),
                fn () => (bool) $attributes['follows_viewer']
            ),
        ];
    }
}
