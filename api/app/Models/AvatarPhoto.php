<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One uploaded picture in the owner's profile-photo library. */
class AvatarPhoto extends Model
{
    public const KINDS = ['f', 'm', 'other'];

    protected $guarded = [];
}
