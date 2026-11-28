<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Models\Interest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MeController extends Controller
{
    public function show(Request $request): MeResource
    {
        return new MeResource($request->user());
    }

    public function update(Request $request): MeResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:50'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:160'],
            'location' => ['sometimes', 'nullable', 'string', 'max:60'],
            'website' => ['sometimes', 'nullable', 'url:http,https', 'max:120'],
            'language' => ['sometimes', 'required', 'string', 'max:8'],
            'onboarded' => ['sometimes', 'accepted'],
        ]);

        $user = $request->user();
        $user->fill(collect($data)->except('onboarded')->all());

        if (isset($data['onboarded']) && $user->onboarded_at === null) {
            $user->onboarded_at = now();
        }

        $user->save();

        return new MeResource($user);
    }

    public function interests(Request $request): MeResource
    {
        $data = $request->validate([
            'interests' => ['required', 'array', 'min:1', 'max:20'],
            'interests.*' => ['string', 'exists:interests,slug'],
        ]);

        $ids = Interest::query()->whereIn('slug', $data['interests'])->pluck('id');
        $request->user()->interests()->sync($ids);

        return new MeResource($request->user());
    }

    public function avatar(Request $request): MeResource
    {
        return $this->storeImage($request, 'avatar', 'avatar_path', 'avatars', 2048);
    }

    public function cover(Request $request): MeResource
    {
        return $this->storeImage($request, 'cover', 'cover_path', 'covers', 4096);
    }

    private function storeImage(Request $request, string $field, string $column, string $folder, int $maxKb): MeResource
    {
        $request->validate([
            $field => ['required', 'image', 'mimes:jpg,jpeg,png,webp', "max:{$maxKb}"],
        ], [
            "{$field}.max" => 'That image is too large. Choose one under '.($maxKb / 1024).' MB.',
            "{$field}.image" => 'That file isn\'t an image. Use a JPG, PNG or WebP.',
            "{$field}.mimes" => 'Use a JPG, PNG or WebP image.',
            "{$field}.uploaded" => 'That image is too large. Choose one under '.($maxKb / 1024).' MB.',
        ]);

        $user = $request->user();
        $old = $user->{$column};

        $user->{$column} = $request->file($field)->store("networks/{$user->network_id}/{$folder}", 'public');
        $user->save();

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return new MeResource($user);
    }
}
