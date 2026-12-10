<?php

namespace App\Networks;

use App\Models\Network;
use App\Models\User;
use App\Tenancy\NetworkScope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * How the platform owner steps into any network's own dashboard.
 *
 * Each network has one hidden staff account for this. It is an
 * administrator of that network and nothing else: it is never listed,
 * suggested, counted as a member or searchable, and it has no password.
 * The only way to use it is a link made from the platform dashboard, good
 * once and for one minute.
 */
final class PlatformAccess
{
    private const SECONDS = 60;

    public static function accountFor(Network $network): User
    {
        $account = User::query()->withoutGlobalScope(NetworkScope::class)
            ->where('network_id', $network->id)->where('is_hidden', true)->first();

        if ($account) {
            return $account;
        }

        $account = new User(['name' => 'Platform owner', 'username' => 'owner_'.Str::lower(Str::random(10))]);
        $account->network_id = $network->id;
        $account->is_hidden = true;
        $account->role = 'network_admin';
        $account->onboarded_at = now();
        $account->save();

        return $account;
    }

    /** A link that signs the platform owner in to this network's dashboard. */
    public static function link(Network $network): string
    {
        $code = Str::random(64);
        Cache::put('handoff:'.hash('sha256', $code), ['user' => self::accountFor($network)->id, 'network' => $network->id], self::SECONDS);

        return $network->url('api/session/enter?code='.$code);
    }

    /** The account a code stands for, once, if it was made for this network. */
    public static function redeem(string $code, int $networkId): ?User
    {
        $entry = Cache::pull('handoff:'.hash('sha256', $code));

        if (! is_array($entry) || $entry['network'] !== $networkId) {
            return null;
        }

        return User::query()->withoutGlobalScope(NetworkScope::class)
            ->where('network_id', $networkId)->where('is_hidden', true)->find($entry['user']);
    }
}
