<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One-time links sent by email. Only a hash of each token is stored, so a
 * copy of the database cannot be used to reset anyone's password.
 */
class EmailTokens
{
    public const RESET = 'reset';      // forgot password: 60 minutes

    public const INVITE = 'invite';    // administrator invitation: 7 days

    public const VERIFY = 'verify';    // confirm email address: 3 days

    private const LIFETIME_MINUTES = [self::RESET => 60, self::INVITE => 10080, self::VERIFY => 4320];

    public function create(User $user, string $purpose): string
    {
        $token = Str::random(64);

        // A newer link replaces any unused older one of the same kind.
        DB::table('email_tokens')->where('user_id', $user->id)->where('purpose', $purpose)->whereNull('used_at')->delete();

        DB::table('email_tokens')->insert([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(self::LIFETIME_MINUTES[$purpose]),
            'created_at' => now(),
        ]);

        return $token;
    }

    /**
     * Use a token up and return whose it was, or null when it is unknown,
     * expired, already used, or belongs to another network.
     *
     * @param  list<string>  $purposes
     */
    public function consume(string $token, array $purposes): ?User
    {
        return DB::transaction(function () use ($token, $purposes) {
            $row = DB::table('email_tokens')
                ->where('token_hash', hash('sha256', $token))
                ->whereIn('purpose', $purposes)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            // User queries are limited to the current network.
            $user = $row ? User::query()->where('is_ai', false)->find($row->user_id) : null;

            if (! $user) {
                return null;
            }

            DB::table('email_tokens')->where('id', $row->id)->update(['used_at' => now()]);

            return $user;
        });
    }
}
