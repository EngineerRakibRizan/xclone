<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One run of making profile pictures, with its progress. */
class AvatarBatch extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['cost_usd' => 'float'];
    }

    public function finished(): bool
    {
        return in_array($this->status, ['done', 'failed', 'stopped'], true);
    }
}
