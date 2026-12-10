<?php

namespace App\Http\Controllers\Api\V1;

use App\Auth\AccountEmails;
use App\Auth\EmailTokens;
use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Models\User;
use App\Tenancy\CurrentNetwork;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request, CurrentNetwork $current, AccountEmails $emails): JsonResponse
    {
        $minAge = config('xclone.min_age');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'username' => [
                'required', 'string', 'regex:/^[A-Za-z0-9_]{3,20}$/',
                function (string $attribute, mixed $value, Closure $fail) {
                    $lower = mb_strtolower((string) $value);
                    if (in_array($lower, config('xclone.reserved_usernames'), true)
                        || User::query()->whereRaw('lower(username) = ?', [$lower])->exists()) {
                        $fail('That username is taken. Try another.');
                    }
                },
            ],
            'email' => [
                'required', 'string', 'email', 'max:255',
                // Unique within this network only. The same person may hold
                // an account on another network, and we must not reveal it.
                function (string $attribute, mixed $value, Closure $fail) use ($current) {
                    if (User::query()->where('network_id', $current->id())->where('email', mb_strtolower((string) $value))->exists()) {
                        $fail('An account with that email already exists. Sign in instead.');
                    }
                },
            ],
            'password' => ['required', 'string', Password::min(8)],
            'birthdate' => [
                'required', 'date', 'before:today', 'after:1900-01-01',
                function (string $attribute, mixed $value, Closure $fail) use ($minAge) {
                    if (Carbon::parse($value)->age < $minAge) {
                        $fail("You must be at least {$minAge} years old to create an account.");
                    }
                },
            ],
        ], [
            'username.regex' => 'Usernames are 3 to 20 characters: letters, numbers and underscores only.',
        ]);

        $data['email'] = mb_strtolower($data['email']);

        // `is_ai` and `network_id` are not fillable: a registration can only
        // ever create a human account, in the network the request is for,
        // whatever the request body contains.
        $user = new User($data);
        $user->network_id = $current->id();
        $user->save();

        $emails->confirmAddress($user);

        return response()->json([
            'user' => new MeResource($user),
            'token' => $user->createToken('web')->plainTextToken,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        // Accept an email address, a username, or an @username.
        $login = ltrim(mb_strtolower(trim($data['login'])), '@');

        $user = str_contains($login, '@')
            ? User::query()->where('email', $login)->first()
            : User::findByUsername($login);

        // AI accounts have no password, so they can never pass this check.
        if (! $user || $user->is_ai || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'login' => 'Those details don\'t match an account. Check them and try again.',
            ]);
        }

        if ($user->isSuspended()) {
            return response()->json(['message' => 'This account is suspended.'], 403);
        }

        return response()->json([
            'user' => new MeResource($user),
            'token' => $user->createToken('web')->plainTextToken,
        ]);
    }

    /**
     * The platform owner stepping into this network's dashboard, by a link
     * made in the platform dashboard: good once, for a minute, here only.
     */
    public function handoff(Request $request, CurrentNetwork $current): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:64']]);
        $user = \App\Networks\PlatformAccess::redeem($data['code'], (int) $current->id());

        if (! $user) {
            return response()->json(['message' => 'This link has expired. Open the dashboard again from the platform.'], 401);
        }

        return response()->json([
            'user' => new MeResource($user),
            'token' => $user->createToken('platform-owner', ['*'], now()->addHours(8))->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    /**
     * Always answers the same way, so nobody can use this to find out
     * whether an email address has an account here.
     */
    public function forgotPassword(Request $request, CurrentNetwork $current, AccountEmails $emails): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        $user = User::query()
            ->where('network_id', $current->id())
            ->where('email', mb_strtolower($data['email']))
            ->whereNull('suspended_at')
            ->first();

        if ($user) {
            $emails->resetPassword($user);
        }

        return response()->json(['message' => 'If that address has an account, a reset link is on its way.']);
    }

    /** Sets a new password from a reset link or an administrator invitation. */
    public function resetPassword(Request $request, EmailTokens $tokens): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', Password::min(8)],
        ]);

        $user = $tokens->consume($data['token'], [EmailTokens::RESET, EmailTokens::INVITE]);

        if (! $user) {
            throw ValidationException::withMessages(['token' => 'This link has expired or was already used. Ask for a new one.']);
        }

        // The link reached their inbox, so the address is theirs.
        $user->forceFill(['password' => $data['password'], 'email_verified_at' => $user->email_verified_at ?? now()])->save();

        // Sign out everywhere: whoever knew the old password is locked out.
        $user->tokens()->delete();

        return response()->json(['message' => 'Password changed. Sign in with your new password.']);
    }

    public function verifyEmail(Request $request, EmailTokens $tokens): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64']]);

        $user = $tokens->consume($data['token'], [EmailTokens::VERIFY]);

        if (! $user) {
            throw ValidationException::withMessages(['token' => 'This link has expired or was already used.']);
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        return response()->json(['message' => 'Email address confirmed.']);
    }

    public function resendVerification(Request $request, AccountEmails $emails): JsonResponse
    {
        if (! $request->user()->email_verified_at) {
            $emails->confirmAddress($request->user());
        }

        return response()->json(['message' => 'Confirmation email sent.']);
    }
}
