<?php

namespace App\Networks;

use App\Models\Network;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Changes to a network's brand, landing page and connections. Used by both
 * the platform owner's dashboard and the network's own administrator, so
 * the same rules apply whoever makes the change.
 */
class NetworkEditor
{
    public const IMAGE_KINDS = ['logo', 'banner', 'gallery'];

    /** Validation rules for the fields a network administrator may change. */
    public static function contentRules(): array
    {
        return [
            'accent_color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'headline' => ['sometimes', 'nullable', 'string', 'max:120'],
            'intro' => ['sometimes', 'nullable', 'string', 'max:600'],
            'landing_template' => ['sometimes', 'string', Rule::in(config('xclone.landing_templates'))],
            'logo_plate' => ['sometimes', 'string', Rule::in(LogoInspector::PLATES)],
            'terms_text' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'privacy_text' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ];
    }

    public static function imageRules(string $kind): array
    {
        // SVG is refused: it can carry script.
        return ['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.($kind === 'logo' ? 1024 : 4096)]];
    }

    /** @param array<string, mixed> $data already validated with contentRules() */
    public function updateContent(Network $network, array $data): Network
    {
        if (isset($data['accent_color'])) {
            $data['accent_color'] = strtolower($data['accent_color']);
        }

        $network->fill($data)->save();

        return $network;
    }

    public function storeImage(Network $network, string $kind, UploadedFile $file): Network
    {
        $path = $file->storeAs("networks/{$network->id}/brand", $kind.'-'.Str::random(12).'.'.$file->extension(), 'public');

        if ($kind === 'gallery') {
            $gallery = array_values($network->gallery ?? []);

            if (count($gallery) >= Network::MAX_GALLERY) {
                Storage::disk('public')->delete($path);

                throw new InvalidArgumentException('The gallery holds at most '.Network::MAX_GALLERY.' images. Remove one first.');
            }

            $network->forceFill(['gallery' => [...$gallery, $path]])->save();

            return $network;
        }

        $column = $kind === 'logo' ? 'logo_path' : 'banner_path';
        $old = $network->{$column};
        $network->forceFill([$column => $path, ...($kind === 'logo' ? [
            'logo_ratio' => LogoInspector::ratio($file->getRealPath()),
            'logo_plate' => LogoInspector::suggestedPlate($file->getRealPath()),
        ] : [])])->save();

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return $network;
    }

    public function removeImage(Network $network, string $kind, ?int $index = null): Network
    {
        if ($kind === 'gallery') {
            $gallery = array_values($network->gallery ?? []);

            if ($index !== null && isset($gallery[$index])) {
                Storage::disk('public')->delete($gallery[$index]);
                unset($gallery[$index]);
                $network->forceFill(['gallery' => array_values($gallery)])->save();
            }

            return $network;
        }

        $column = $kind === 'logo' ? 'logo_path' : 'banner_path';

        if ($network->{$column}) {
            Storage::disk('public')->delete($network->{$column});
            $network->forceFill([$column => null, ...($kind === 'logo' ? ['logo_ratio' => null, 'logo_plate' => 'none'] : [])])->save();
        }

        return $network;
    }

    public static function integrationRules(): array
    {
        return [
            'ai_provider' => ['sometimes', 'nullable', Rule::in(['anthropic', 'openai', 'gemini'])],
            'ai_key' => ['sometimes', 'nullable', 'string', 'max:300'],
            'ai_model' => ['sometimes', 'nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:\-]+$/'],
            'mail_key' => ['sometimes', 'nullable', 'string', 'max:300'],
            'mail_from_address' => ['sometimes', 'nullable', 'email', 'max:255'],
            'mail_from_name' => ['sometimes', 'nullable', 'string', 'max:80'],
        ];
    }

    /**
     * Save a network's own AI and email settings. Each group is only
     * accepted when the platform owner has allowed it for this network.
     * A key field left out keeps the saved key; an empty one removes it.
     *
     * @param  array<string, mixed>  $data  already validated with integrationRules()
     */
    public function updateIntegrations(Network $network, array $data): Network
    {
        $ai = array_intersect_key($data, array_flip(['ai_provider', 'ai_key', 'ai_model']));
        $mail = array_intersect_key($data, array_flip(['mail_key', 'mail_from_address', 'mail_from_name']));

        if ($ai && ! $network->allow_own_ai_keys) {
            throw new InvalidArgumentException('This network is not allowed to use its own AI key.');
        }

        if ($mail && ! $network->allow_own_email_keys) {
            throw new InvalidArgumentException('This network is not allowed to use its own email key.');
        }

        $network->forceFill(array_map(fn ($value) => $value === '' ? null : $value, [...$ai, ...$mail]))->save();

        return $network;
    }

    /**
     * What an administrator sees about the network's connections. Keys are
     * never returned, only whether one is saved and its last four characters.
     *
     * @return array<string, mixed>
     */
    public static function integrations(Network $network): array
    {
        return [
            'allow_own_ai_keys' => $network->allow_own_ai_keys,
            'allow_own_email_keys' => $network->allow_own_email_keys,
            'ai_provider' => $network->ai_provider,
            'ai_model' => $network->ai_model,
            'ai_key_set' => (bool) $network->ai_key,
            'ai_key_hint' => $network->ai_key ? '…'.substr($network->ai_key, -4) : null,
            'ai_active' => $network->usesOwnAiKey(),
            'mail_from_address' => $network->mail_from_address,
            'mail_from_name' => $network->mail_from_name,
            'mail_key_set' => (bool) $network->mail_key,
            'mail_key_hint' => $network->mail_key ? '…'.substr($network->mail_key, -4) : null,
            'mail_active' => (bool) $network->usesOwnMailKey(),
        ];
    }

    /**
     * Brand and landing content, for editing screens and the public page.
     *
     * @return array<string, mixed>
     */
    public static function content(Network $network): array
    {
        return [
            'name' => $network->name,
            'slug' => $network->slug,
            'logo_url' => $network->logoUrl(),
            'logo_ratio' => $network->logo_ratio === null ? null : (float) $network->logo_ratio,
            'logo_plate' => $network->logo_plate ?? 'none',
            'accent_color' => $network->accent_color,
            'headline' => $network->headlineText(),
            'intro' => $network->introText(),
            'landing_template' => $network->landing_template,
            'banner_url' => $network->bannerUrl(),
            'gallery_urls' => $network->galleryUrls(),
        ];
    }
}
