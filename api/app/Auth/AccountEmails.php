<?php

namespace App\Auth;

use App\Mail\Mailer;
use App\Models\Network;
use App\Models\User;
use App\Tenancy\NetworkScope;

/**
 * The emails an account can receive, and the links inside them.
 */
class AccountEmails
{
    public function __construct(private EmailTokens $tokens, private Mailer $mailer) {}

    public function confirmAddress(User $user): void
    {
        $network = $this->networkOf($user);
        $token = $this->tokens->create($user, EmailTokens::VERIFY);

        $this->mailer->queue(
            $network, $user->getAttributes()['email'],
            "Confirm your email for {$network->name}",
            "Welcome to {$network->name}",
            ['Please confirm that this is your email address. The link works for 3 days.'],
            'Confirm email address', $network->url('verify-email?token='.$token),
        );
    }

    public function resetPassword(User $user): void
    {
        $network = $this->networkOf($user);
        $token = $this->tokens->create($user, EmailTokens::RESET);

        $this->mailer->queue(
            $network, $user->getAttributes()['email'],
            "Reset your {$network->name} password",
            'Reset your password',
            ['Someone asked to reset the password for this account. If that was you, choose a new password within 60 minutes.', 'If it was not you, ignore this email. Your password stays the same.'],
            'Choose a new password', $network->url('reset-password?token='.$token),
        );
    }

    public function inviteAdministrator(User $user): void
    {
        $network = $this->networkOf($user);
        $token = $this->tokens->create($user, EmailTokens::INVITE);

        $this->mailer->queue(
            $network, $user->getAttributes()['email'],
            $user->role === 'operator' ? "You have been added to the {$network->name} team" : "You are the administrator of {$network->name}",
            "{$network->name} is ready",
            ["Your community is live at {$network->url()}.", $user->role === 'operator'
                ? 'You have been added as an operator: you can answer members, publish for the business and moderate. Choose a password to sign in. The link works for 7 days.'
                : 'You have been made its administrator. Choose a password to sign in. The link works for 7 days.'],
            'Choose your password', $network->url('reset-password?token='.$token),
        );
    }

    private function networkOf(User $user): Network
    {
        return Network::query()->withoutGlobalScope(NetworkScope::class)->findOrFail($user->network_id);
    }
}
