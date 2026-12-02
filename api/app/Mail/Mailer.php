<?php

namespace App\Mail;

use App\Jobs\SendEmail;
use App\Models\Network;
use App\Platform\Settings;
use App\Tenancy\NetworkScope;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends email through Resend.
 *
 * Mail for a network goes out under that network's name. It uses the
 * network's own Resend key and sender address when the platform owner has
 * allowed that and the network has saved them; otherwise the platform's.
 *
 * With no key configured anywhere, the message is written to the log
 * instead, so local development works without an account.
 */
class Mailer
{
    private const ENDPOINT = 'https://api.resend.com/emails';

    public function __construct(private Settings $settings) {}

    /**
     * Queue a simple message: a heading, a few paragraphs, and optionally
     * one button.
     *
     * @param  list<string>  $lines
     */
    public function queue(?Network $network, string $to, string $subject, string $heading, array $lines, ?string $actionLabel = null, ?string $actionUrl = null): void
    {
        SendEmail::dispatch($network?->id, $to, $subject, $heading, $lines, $actionLabel, $actionUrl);
    }

    /**
     * Send now. Returns the provider's message id, or null when the message
     * was only logged because no key is set.
     *
     * @param  list<string>  $lines
     */
    public function send(?int $networkId, string $to, string $subject, string $heading, array $lines, ?string $actionLabel = null, ?string $actionUrl = null): ?string
    {
        $network = $networkId ? Network::query()->withoutGlobalScope(NetworkScope::class)->find($networkId) : null;
        $sender = $this->senderFor($network);

        $view = [
            'brand' => $sender['name'],
            'accent' => $network?->accent_color ?? '#111a2b',
            'heading' => $heading,
            'lines' => $lines,
            'actionLabel' => $actionLabel,
            'actionUrl' => $actionUrl,
        ];

        $text = implode("\n\n", array_filter([$heading, ...$lines, $actionUrl ? "{$actionLabel}: {$actionUrl}" : null]));

        if (empty($sender['key'])) {
            Log::info("Email not sent (no Resend key set). To: {$to}. Subject: {$subject}\n{$text}");

            return null;
        }

        return $this->deliver($sender['key'], [
            'from' => "{$sender['name']} <{$sender['address']}>",
            'to' => [$to],
            'subject' => $subject,
            'html' => view('emails.message', $view)->render(),
            'text' => $text,
        ]);
    }

    /** Send a one-line test message with the given key, to prove it works. */
    public function test(string $key, string $fromAddress, string $fromName, string $to): string
    {
        return $this->deliver($key, [
            'from' => "{$fromName} <{$fromAddress}>",
            'to' => [$to],
            'subject' => 'Test email',
            'html' => view('emails.message', [
                'brand' => $fromName,
                'accent' => '#111a2b',
                'heading' => 'Email is working',
                'lines' => ['This test message confirms that the email key and sender address are set up correctly.'],
                'actionLabel' => null,
                'actionUrl' => null,
            ])->render(),
            'text' => 'Email is working. This test message confirms that the email key and sender address are set up correctly.',
        ]);
    }

    /** @return array{key: ?string, address: string, name: string} */
    public function senderFor(?Network $network): array
    {
        if ($network?->usesOwnMailKey()) {
            return [
                'key' => $network->mail_key,
                'address' => $network->mail_from_address,
                'name' => $network->mail_from_name ?: $network->name,
            ];
        }

        return [
            'key' => $this->settings->get('mail.resend_key'),
            'address' => (string) $this->settings->get('mail.from_address'),
            // Platform key, but still the network's name in the inbox.
            'name' => $network?->name ?? (string) $this->settings->get('mail.from_name'),
        ];
    }

    /** @param array<string, mixed> $payload */
    private function deliver(string $key, array $payload): string
    {
        // Display names must not break out of the "Name <address>" form.
        $payload['from'] = str_replace(["\r", "\n", '"'], ' ', $payload['from']);

        try {
            $response = Http::withToken($key)->timeout(15)->post(self::ENDPOINT, $payload);
        } catch (ConnectionException $e) {
            throw new MailFailed('Could not reach Resend: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new MailFailed('Resend returned HTTP '.$response->status().': '.($response->json('message') ?? 'no detail'));
        }

        return (string) $response->json('id');
    }
}
