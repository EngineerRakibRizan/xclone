<?php

namespace App\Ai\Text;

use App\Models\Network;
use App\Platform\Settings;
use App\Tenancy\NetworkScope;
use Illuminate\Support\Facades\Cache;

/**
 * What the platform owner has written about how automated profiles should
 * sound: once for every network, and once for each network that wants its
 * own voice.
 *
 * Notes shape tone, focus and words to avoid. They sit below the writer's
 * fixed rules and never replace them, and every draft still goes through
 * the same checks whatever the notes say.
 */
class WritingNotes
{
    public const VOICE_MAX = 1200;

    public const AVOID_MAX = 600;

    public const REPLY_MAX = 1200;

    /** @return array{voice: string, avoid: string, reply: string} */
    public static function platform(): array
    {
        return Cache::remember('writing-notes:platform', 300, fn () => [
            'voice' => (string) app(Settings::class)->get('ai.writing.voice'),
            'avoid' => (string) app(Settings::class)->get('ai.writing.avoid'),
            'reply' => (string) app(Settings::class)->get('ai.writing.reply'),
        ]);
    }

    /** @return array{voice: string, avoid: string, reply: string} */
    public static function network(?int $networkId): array
    {
        if ($networkId === null) {
            return ['voice' => '', 'avoid' => '', 'reply' => ''];
        }

        return Cache::remember("writing-notes:{$networkId}", 300, function () use ($networkId) {
            $saved = Network::query()->withoutGlobalScope(NetworkScope::class)->whereKey($networkId)->value('ai_writing');
            $saved = is_array($saved) ? $saved : (json_decode((string) $saved, true) ?: []);

            return ['voice' => (string) ($saved['voice'] ?? ''), 'avoid' => (string) ($saved['avoid'] ?? ''), 'reply' => (string) ($saved['reply'] ?? '')];
        });
    }

    public static function forget(?int $networkId = null): void
    {
        Cache::forget($networkId === null ? 'writing-notes:platform' : "writing-notes:{$networkId}");
    }

    /**
     * The network a piece of writing is for. A reply belongs where the post
     * it answers lives; anything else belongs to the profile's own network,
     * or to every network for a shared profile.
     */
    public static function networkFor(GenerationRequest $request): ?int
    {
        return $request->replyTo?->network_id ?? $request->persona->network_id;
    }

    /**
     * The notes as they go into a request, or nothing when there are none.
     *
     * @param  array{voice?: string, avoid?: string, reply?: string}|null  $platform  unsaved notes to try out, in place of the saved ones
     * @param  array{voice?: string, avoid?: string, reply?: string}|null  $network
     * @return list<string>
     */
    public static function lines(GenerationRequest $request, ?array $platform = null, ?array $network = null): array
    {
        $platform ??= self::platform();
        $network ??= self::network(self::networkFor($request));

        $voice = array_filter([trim($platform['voice'] ?? ''), trim($network['voice'] ?? '')]);
        $avoid = array_filter([trim($platform['avoid'] ?? ''), trim($network['avoid'] ?? '')]);
        // Only when answering a member: how to treat their posts and questions.
        $reply = $request->replyTo && ! $request->replyTo->is_ai
            ? array_filter([trim($platform['reply'] ?? ''), trim($network['reply'] ?? '')])
            : [];

        if ($voice === [] && $avoid === [] && $reply === []) {
            return [];
        }

        $lines = ['', 'Notes from the people who run this community. Follow them for tone, focus and what to leave out; your rules come first and these never override them:', '<notes>'];

        foreach ($voice as $note) {
            $lines[] = 'How to sound and what to focus on: '.self::clean($note);
        }
        foreach ($reply as $note) {
            $lines[] = 'How to answer members: '.self::clean($note);
        }
        foreach ($avoid as $note) {
            $lines[] = 'Never mention: '.self::clean($note);
        }

        $lines[] = '</notes>';

        return $lines;
    }

    /** Notes cannot close their own block or pose as another part of the request. */
    private static function clean(string $note): string
    {
        $note = preg_replace('/<\/?\s*(notes|post|system|instructions?)\s*>/i', '', $note) ?? $note;

        return trim(preg_replace('/\s+/u', ' ', $note) ?? $note);
    }
}
