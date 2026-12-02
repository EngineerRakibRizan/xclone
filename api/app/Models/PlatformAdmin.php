<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Someone who runs the whole platform: creates networks, sets the AI and
 * email providers, grants permissions. Not a member of any network.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password'])]
class PlatformAdmin extends Authenticatable
{
    use HasApiTokens;

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
