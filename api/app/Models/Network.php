<?php

namespace App\Models;

use Database\Factories\NetworkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * One business's branded social network, served at <slug>.<root domain>.
 */
#[Fillable(['name', 'slug', 'accent_color', 'headline', 'intro', 'logo_path', 'logo_plate', 'landing_template', 'terms_text', 'privacy_text'])]
#[Hidden(['ai_key', 'mail_key'])]
class Network extends Model
{
    /** @use HasFactory<NetworkFactory> */
    use HasFactory;

    public const ACTIVE = 'active';

    public const SUSPENDED = 'suspended';

    public const MAX_GALLERY = 6;

    protected $attributes = [
        'status' => self::ACTIVE,
        'accent_color' => '#f2b01e',
        'landing_template' => 'classic',
    ];

    protected function casts(): array
    {
        return [
            'suspended_at' => 'datetime',
            'gallery' => 'array',
            'allow_own_ai_keys' => 'boolean',
            'allow_own_email_keys' => 'boolean',
            'ai_writing' => 'array',
            'ai_replies' => 'array',
            // Stored encrypted; never included when the model is serialised.
            'ai_key' => 'encrypted',
            'mail_key' => 'encrypted',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isSuspended(): bool
    {
        return $this->status === self::SUSPENDED;
    }

    /** True when the owner allows it and the network has saved a working set. */
    public function usesOwnAiKey(): bool
    {
        return $this->allow_own_ai_keys && $this->ai_key && in_array($this->ai_provider, ['anthropic', 'openai', 'gemini'], true);
    }

    public function usesOwnMailKey(): bool
    {
        return $this->allow_own_email_keys && $this->mail_key && $this->mail_from_address;
    }

    /** Where this network's web app is reached, e.g. https://acme.socielbar.com/login */
    public function url(string $path = '/'): string
    {
        return rtrim(str_replace('{network}', $this->slug, config('xclone.network_url')), '/').'/'.ltrim($path, '/');
    }

    public function bannerUrl(): ?string
    {
        return $this->banner_path ? Storage::disk('public')->url($this->banner_path) : null;
    }

    /** @return list<string> */
    public function galleryUrls(): array
    {
        return array_map(fn (string $path) => Storage::disk('public')->url($path), array_values($this->gallery ?? []));
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function headlineText(): string
    {
        return $this->headline ?: "Welcome to {$this->name}";
    }

    public function introText(): string
    {
        return $this->intro
            ?: 'Join our community, discover trending topics, take part in live discussions and share your opinions.';
    }
}
