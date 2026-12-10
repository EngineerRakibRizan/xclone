<?php

namespace App\Networks;

use App\Models\Network;
use App\Models\User;
use App\Tenancy\NetworkScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The business's own account in its network: its name, its logo, and its
 * staff behind it. Announcements are posted as it, members can message it,
 * and whoever is on shift answers.
 *
 * Nobody signs in as it. It has no email and no password; staff act through
 * it from the dashboard with their own accounts.
 */
final class OfficialAccount
{
    /** The network's official account, created the first time it is needed. */
    public static function for(Network $network): User
    {
        $account = User::query()->withoutGlobalScope(NetworkScope::class)
            ->where('network_id', $network->id)->where('is_official', true)->first();

        $name = Str::limit($network->name, 50, '');

        if ($account) {
            // Follows the business if it is renamed.
            if ($account->name !== $name) {
                $account->forceFill(['name' => $name])->save();
            }

            return $account;
        }

        $account = new User([
            'name' => $name,
            'username' => self::username($network),
            'bio' => Str::limit("The official account of {$network->name}.", 160, ''),
        ]);
        $account->network_id = $network->id;
        $account->is_official = true;
        $account->onboarded_at = now();
        $account->save();

        return $account;
    }

    /** The network's address as a username, made free of anything already taken. */
    private static function username(Network $network): string
    {
        $base = Str::of($network->slug)->lower()->replaceMatches('/[^a-z0-9_]+/', '_')->trim('_')->limit(16, '')->toString();
        $base = strlen($base) >= 3 ? $base : 'official';
        $taken = fn (string $name) => DB::table('users')->whereRaw('lower(username) = ?', [$name])
            ->where(fn ($q) => $q->where('network_id', $network->id)->orWhereNull('network_id'))->exists();

        $username = $base;
        while ($taken($username)) {
            $username = $base.'_'.random_int(10, 999);
        }

        return $username;
    }
}
