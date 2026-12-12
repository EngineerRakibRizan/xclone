<?php

namespace App\Platform;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * Platform-wide settings the owner changes from the dashboard: which AI
 * provider writes the posts, the provider keys, the email sender.
 *
 * A value saved here wins. Where nothing is saved, the value from the
 * server's environment file is used, so a fresh install works from `.env`
 * alone. Secrets are encrypted before they are stored and are never sent
 * back to the browser.
 */
class Settings
{
    public const PROVIDERS = ['template', 'anthropic', 'openai', 'gemini'];

    /** Setting key => the config value used when nothing is saved. */
    private const DEFAULTS = [
        'ai.enabled' => 'ai.enabled',
        'ai.market.driver' => 'ai.market.driver',
        'ai.market.twelvedata_key' => 'ai.market.twelvedata.key',
        'ai.news.driver' => 'ai.news.driver',
        'ai.news.newsdata_key' => 'ai.news.newsdata.key',
        'ai.media.driver' => 'ai.media.driver',
        'ai.media.pixabay_key' => 'ai.media.pixabay.key',
        'ai.media.image_chance' => 'ai.media.image_chance',
        'ai.media.video_chance' => 'ai.media.video_chance',
        'ai.avatars.source' => 'ai.avatars.source',
        'ai.avatars.model' => 'ai.avatars.model',
        'ai.avatars.price' => 'ai.avatars.price',
        'ai.provider' => 'ai.text.driver',
        'ai.daily_budget_usd' => 'ai.budget.daily_usd',
        'ai.max_actions_per_tick' => 'ai.planner.max_actions_per_tick',
        'ai.anthropic.key' => 'ai.text.anthropic.key',
        'ai.anthropic.model' => 'ai.text.anthropic.model',
        'ai.openai.key' => 'ai.text.openai.key',
        'ai.openai.model' => 'ai.text.openai.model',
        'ai.gemini.key' => 'ai.text.gemini.key',
        'ai.gemini.model' => 'ai.text.gemini.model',
        // JSON: model id => {input, output, cache_read} in USD per million tokens.
        'ai.pricing' => null,
        // How automated profiles sound in every network. See App\Ai\Text\WritingNotes.
        'ai.writing.voice' => null,
        'ai.writing.avoid' => null,
        'ai.writing.reply' => null,
        // How profiles answer members' posts. See App\Ai\MemberReplies.
        'ai.replies.mode' => 'all',
        'ai.replies.per_post' => null, // falls back to ai.planner.max_ai_replies_per_post
        'ai.replies.first_within' => 10,
        'mail.resend_key' => 'services.resend.key',
        'mail.from_address' => 'mail.from.address',
        'mail.from_name' => 'mail.from.name',
    ];

    private const SECRETS = ['ai.anthropic.key', 'ai.openai.key', 'ai.gemini.key', 'mail.resend_key', 'ai.market.twelvedata_key', 'ai.news.newsdata_key', 'ai.media.pixabay_key'];

    /** What the dashboard may choose. The price simulator is for development and is never offered. */
    public const MARKET_DRIVERS = ['none', 'twelvedata'];

    public const NEWS_DRIVERS = ['none', 'newsdata'];

    public const MEDIA_DRIVERS = ['none', 'pixabay'];

    /** @var array<string, ?string>|null */
    private ?array $saved = null;

    public function get(string $key): mixed
    {
        $this->assertKnown($key);

        $value = $this->saved()[$key] ?? null;

        if ($value !== null && $value !== '') {
            return in_array($key, self::SECRETS, true) ? $this->decrypt($value) : $value;
        }

        return self::DEFAULTS[$key] ? config(self::DEFAULTS[$key]) : null;
    }

    /** Null or an empty string removes the saved value (back to the default). */
    public function set(string $key, ?string $value): void
    {
        $this->assertKnown($key);

        $value = $value === null ? null : trim($value);

        if ($value === null || $value === '') {
            Setting::query()->whereKey($key)->delete();
        } else {
            Setting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => in_array($key, self::SECRETS, true) ? Crypt::encryptString($value) : $value],
            );
        }

        $this->saved = null;
    }

    /** Whether AI accounts act at all: the dashboard's switch, or the server's setting until it is used. */
    public function engineEnabled(): bool
    {
        return filter_var($this->get('ai.enabled'), FILTER_VALIDATE_BOOLEAN);
    }

    /** How many profiles the planner may wake each minute. Keeps the feed lively without a flood. */
    public function actionsPerTick(): int
    {
        return max(1, min(600, (int) $this->get('ai.max_actions_per_tick')));
    }

    public function has(string $key): bool
    {
        $value = $this->get($key);

        return $value !== null && $value !== '';
    }

    /** "…a1b2" for showing that a secret is set without revealing it. */
    public static function mask(?string $secret): ?string
    {
        return $secret ? '…'.substr($secret, -4) : null;
    }

    /**
     * Prices per million tokens: the built-in list with the owner's own
     * entries laid over it.
     *
     * @return array<string, array{input: float, output: float, cache_read: float}>
     */
    public function pricing(): array
    {
        $own = json_decode((string) ($this->saved()['ai.pricing'] ?? ''), true);

        return array_merge(config('ai.pricing', []), is_array($own) ? $own : []);
    }

    public function setPrice(string $model, float $input, float $output, ?float $cacheRead = null): void
    {
        $own = json_decode((string) ($this->saved()['ai.pricing'] ?? ''), true);
        $own = is_array($own) ? $own : [];
        $own[$model] = ['input' => $input, 'output' => $output, 'cache_read' => $cacheRead ?? round($input / 10, 6)];

        $this->set('ai.pricing', json_encode($own));
    }

    /** @return array<string, ?string> */
    private function saved(): array
    {
        return $this->saved ??= Setting::query()->pluck('value', 'key')->all();
    }

    private function decrypt(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            // The app key changed since this was saved. Treat it as not set.
            return null;
        }
    }

    private function assertKnown(string $key): void
    {
        if (! array_key_exists($key, self::DEFAULTS)) {
            throw new InvalidArgumentException("Unknown setting [{$key}].");
        }
    }
}
