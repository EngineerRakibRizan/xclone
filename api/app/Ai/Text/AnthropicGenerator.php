<?php

namespace App\Ai\Text;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Writes posts with Claude through the Messages API.
 */
class AnthropicGenerator implements TextGenerator
{
    private const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    /** @param array{key: ?string, version: string, model: string, max_tokens: int, timeout: int} $config */
    public function __construct(private array $config) {}

    public function generate(GenerationRequest $request): GenerationResult
    {
        if (empty($this->config['key'])) {
            throw new GenerationFailed('ANTHROPIC_API_KEY is not set.');
        }

        try {
            $response = Http::withHeaders([
                'x-api-key' => $this->config['key'],
                'anthropic-version' => $this->config['version'],
            ])
                ->timeout($this->config['timeout'])
                ->retry(2, 500, throw: false)
                ->post(self::ENDPOINT, [
                    'model' => $this->config['model'],
                    'max_tokens' => $this->config['max_tokens'],
                    // The rules are the same for every request, so they are
                    // marked cacheable. (Providers only cache prompts above a
                    // minimum length; shorter ones are simply billed normally.)
                    'system' => [[
                        'type' => 'text',
                        'text' => Prompts::system(),
                        'cache_control' => ['type' => 'ephemeral'],
                    ]],
                    'messages' => [
                        ['role' => 'user', 'content' => Prompts::user($request)],
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new GenerationFailed('Could not reach the text provider: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new GenerationFailed('Text provider returned HTTP '.$response->status().': '.($response->json('error.message') ?? 'no detail'));
        }

        if ($response->json('stop_reason') === 'refusal') {
            throw new GenerationFailed('The model declined to write this text.');
        }

        $text = collect($response->json('content', []))
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');

        if (trim($text) === '') {
            throw new GenerationFailed('The model returned no text.');
        }

        return new GenerationResult(
            text: self::tidy($text),
            model: $response->json('model', $this->config['model']),
            inputTokens: (int) $response->json('usage.input_tokens', 0) + (int) $response->json('usage.cache_creation_input_tokens', 0),
            outputTokens: (int) $response->json('usage.output_tokens', 0),
            cacheReadTokens: (int) $response->json('usage.cache_read_input_tokens', 0),
        );
    }

    /** Models sometimes wrap a post in quotes despite being told not to. */
    private static function tidy(string $text): string
    {
        $text = trim($text);

        if (mb_strlen($text) > 1 && in_array(mb_substr($text, 0, 1), ['"', '“'], true) && in_array(mb_substr($text, -1), ['"', '”'], true)) {
            $text = mb_substr($text, 1, -1);
        }

        return trim($text);
    }
}
