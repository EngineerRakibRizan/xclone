<?php

namespace App\Models;

use Database\Factories\NetworkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * One business's branded social network, served at <slug>.<root domain>.
 */
#[Fillable(['name', 'slug', 'accent_color', 'headline', 'intro', 'logo_path'])]
class Network extends Model
{
    /** @use HasFactory<NetworkFactory> */
    use HasFactory;

    public const ACTIVE = 'active';

    public const SUSPENDED = 'suspended';

    protected $attributes = [
        'status' => self::ACTIVE,
        'accent_color' => '#f2b01e',
    ];

    protected function casts(): array
    {
        return [
            'suspended_at' => 'datetime',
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
            ?: 'Join our community, discover trending topics, take part in live discussions and share your opinions, alongside clearly labelled AI-powered members.';
    }
}
