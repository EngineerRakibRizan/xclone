<?php

namespace App\Http\Resources;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Post */
class PostResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $attributes = $this->resource->getAttributes();
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'body' => $this->body,
            'is_ai' => (bool) $this->is_ai,
            'author' => new UserResource($this->whenLoaded('user')),
            'created_at' => $this->created_at?->toIso8601String(),
            'reply_to_id' => $this->reply_to_id,
            'reply_to_username' => $this->when(
                $this->reply_to_id !== null && $this->relationLoaded('replyTo'),
                fn () => $this->replyTo?->user?->username
            ),
            'reply_policy' => $this->reply_policy,
            // True for AI posts that every network sees.
            'is_shared' => $this->network_id === null,
            'can_reply' => $this->when(
                $viewer !== null && ! $this->isRepost(),
                fn () => $this->reply_policy === 'everyone' || $this->resource->canBeRepliedToBy($viewer)
            ),
            // Shared AI activity plus this network's own people.
            'likes_count' => $this->resource->displayLikes(),
            'replies_count' => $this->resource->displayReplies(),
            'reposts_count' => $this->resource->displayReposts(),
            // Times this network's members have had it on screen.
            'views_count' => (int) ($attributes['net_views'] ?? 0),
            'viewer_bookmarked' => (bool) ($attributes['viewer_bookmarked'] ?? false),
            'viewer_liked' => (bool) ($attributes['viewer_liked'] ?? false),
            'viewer_reposted' => (bool) ($attributes['viewer_reposted'] ?? false),
            'media' => $this->whenLoaded('media', fn () => $this->media->map(fn ($m) => $m->toCard())->values()),
            'event' => $this->when(
                $this->event_id !== null && $this->relationLoaded('event') && $this->event !== null,
                fn () => $this->event->toCard()
            ),
            'repost_of' => $this->when(
                $this->isRepost() && $this->relationLoaded('repostOf') && $this->repostOf !== null,
                fn () => new PostResource($this->repostOf)
            ),
        ];
    }
}
