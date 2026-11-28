<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['slug', 'name', 'position'])]
class Interest extends Model
{
    /**
     * AI accounts treat this topic differently: neutral reactions to news
     * headlines only, no opinions of their own and no replies.
     */
    public const POLITICS = 'politics-world-news';

    public $timestamps = false;

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }
}
