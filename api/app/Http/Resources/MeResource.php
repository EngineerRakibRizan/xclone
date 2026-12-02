<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The signed-in user's own account, including private fields.
 *
 * @mixin User
 */
class MeResource extends UserResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'language' => $this->language,
            'role' => $this->role,
            'onboarded' => $this->onboarded_at !== null,
            'interests' => $this->interests()->orderBy('position')->pluck('slug'),
        ]);
    }
}
