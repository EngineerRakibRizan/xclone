<?php

namespace App\Ai\Avatars;

use App\Models\AvatarPhoto;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The owner's uploaded profile pictures, handed out at random.
 *
 * A woman's name gets a picture from the women's set, a man's from the
 * men's, and a nickname or caption gets one from "other" (pets, views,
 * objects). Each picture goes to one profile only. When a set runs out, the
 * remaining profiles simply wait until more are uploaded.
 */
class AvatarLibrary
{
    public function __construct(private AvatarStore $store) {}

    /** Adds one uploaded picture, shrunk to profile size. */
    public function add(string $bytes, string $kind): AvatarPhoto
    {
        return AvatarPhoto::create(['kind' => $kind, 'path' => $this->store->put($bytes, 'avatars/library')]);
    }

    /**
     * Gives the profile a picture that suits it, if there is one left.
     *
     * @return string|null "face", "scene" or "none" when settled; null when the library has nothing suitable left
     */
    public function assign(User $profile): ?string
    {
        $plan = AvatarPlan::for($profile);

        if ($plan['kind'] === AvatarPlan::NONE) {
            $this->mark($profile, AvatarPlan::NONE);

            return AvatarPlan::NONE;
        }

        $kind = $plan['kind'] === AvatarPlan::FACE ? AvatarPlan::person($profile)[0] : 'other';

        $path = DB::transaction(function () use ($kind, $profile) {
            // Skip rows another worker is taking at this moment.
            $photo = AvatarPhoto::query()->where('kind', $kind)->whereNull('user_id')->inRandomOrder()->lock('for update skip locked')->first();
            $photo?->update(['user_id' => $profile->id]);

            return $photo?->path;
        });

        if (! $path) {
            return null;
        }

        $this->mark($profile, $plan['kind'], $path);

        return $plan['kind'];
    }

    /** @return array<string, array{total: int, unused: int}> */
    public function counts(): array
    {
        $rows = AvatarPhoto::query()->selectRaw('kind, count(*) as total, count(*) filter (where user_id is null) as unused')->groupBy('kind')->get()->keyBy('kind');

        return collect(AvatarPhoto::KINDS)->mapWithKeys(fn (string $kind) => [$kind => [
            'total' => (int) ($rows[$kind]->total ?? 0), 'unused' => (int) ($rows[$kind]->unused ?? 0),
        ]])->all();
    }

    private function mark(User $profile, string $kind, ?string $path = null): void
    {
        $profile->ai_profile = [...($profile->ai_profile ?? []), 'avatar' => $kind];

        if ($path) {
            $profile->avatar_path = $path;
        }

        $profile->save();
    }
}
