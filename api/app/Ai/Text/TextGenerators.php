<?php

namespace App\Ai\Text;

use App\Models\Network;
use App\Platform\Settings;
use App\Tenancy\NetworkScope;
use InvalidArgumentException;

/**
 * Chooses which language model writes a piece of text, and whose key pays.
 *
 * Shared AI content (posts every network sees) is always written with the
 * platform's provider and key. Text written inside one network, such as a
 * reply to one of its members, uses that network's own provider and key
 * when the platform owner has allowed it and the network has saved one.
 */
class TextGenerators
{
    public function __construct(private Settings $settings) {}

    /** @return array{0: TextGenerator, 1: bool} the generator, and whether the network's own key is used */
    public function for(?int $networkId): array
    {
        $network = $networkId ? Network::query()->withoutGlobalScope(NetworkScope::class)->find($networkId) : null;

        if ($network?->usesOwnAiKey()) {
            return [$this->make($network->ai_provider, $network->ai_key, $network->ai_model), true];
        }

        return [$this->platform(), false];
    }

    /** Resolved through the container so tests can swap in a fake. */
    public function platform(): TextGenerator
    {
        return app(TextGenerator::class);
    }

    public function buildPlatform(): TextGenerator
    {
        $provider = (string) $this->settings->get('ai.provider');

        if ($provider === 'template') {
            return new TemplateGenerator;
        }

        if (! in_array($provider, Settings::PROVIDERS, true)) {
            throw new InvalidArgumentException("Unknown AI text provider [{$provider}].");
        }

        return $this->make($provider, $this->settings->get("ai.{$provider}.key"), $this->settings->get("ai.{$provider}.model"));
    }

    public function make(string $provider, ?string $key, ?string $model): TextGenerator
    {
        $model = $model ?: (string) config("ai.text.{$provider}.model");
        $maxTokens = (int) config('ai.text.max_tokens');
        $timeout = (int) config('ai.text.timeout');

        return match ($provider) {
            'anthropic' => new AnthropicGenerator($key, $model, $maxTokens, $timeout),
            'openai' => new OpenAiGenerator($key, $model, $maxTokens, $timeout),
            'gemini' => new GeminiGenerator($key, $model, $maxTokens, $timeout),
            default => throw new InvalidArgumentException("Unknown AI text provider [{$provider}]."),
        };
    }

    /**
     * Ask the provider for one short sentence, to prove a key and model
     * work. Returns what came back, or throws GenerationFailed with the
     * provider's own error message.
     */
    public function test(string $provider, ?string $key, ?string $model): GenerationResult
    {
        return $this->make($provider, $key, $model)->generate(GenerationRequest::connectionTest());
    }
}
