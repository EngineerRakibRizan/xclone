<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A stored picture or short video a post can carry. */
class Media extends Model
{
    protected $guarded = [];

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    public function posterUrl(): ?string
    {
        return $this->poster_path ? Storage::disk('public')->url($this->poster_path) : null;
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'kind' => $this->kind,
            'url' => $this->url(),
            'poster_url' => $this->posterUrl(),
            'width' => (int) $this->width,
            'height' => (int) $this->height,
            'duration' => $this->duration,
            'alt' => $this->alt,
            'credit' => $this->credit,
            'credit_url' => $this->credit_url,
        ];
    }
}
