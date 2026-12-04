<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One bulk creation of automated profiles, with its progress. */
class PersonaBatch extends Model
{
    public const CHUNK = 200;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['topics' => 'array', 'languages' => 'array'];
    }

    public function done(): bool
    {
        return in_array($this->status, ['done', 'failed'], true);
    }
}
