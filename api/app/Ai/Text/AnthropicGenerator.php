<?php

namespace App\Ai\Text;

/**
 * Writes posts with Claude through the Messages API.
 */
class AnthropicGenerator extends HttpGenerator
{
    private const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    protected function provider(): string
    {
        return 'Anthropic';
    }

    public function generate(GenerationRequest $request): GenerationResult
    {
        $response = $this->request(fn () => $this->http()->withHeaders([
            'x-api-key' => $this->key,
            'anthropic-version' => config('ai.text.anthropic.version'),
        ])
            ->post(self::ENDPOINT, [
                'model' => $this->model,
                'max_tokens' => $this->maxTokens,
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
            ]));

        if ($response->json('stop_reason') === 'refusal') {
            throw new GenerationFailed('The model declined to write this text.');
        }

        $text = collect($response->json('content', []))->where('type', 'text')->pluck('text')->implode('');

        return $this->finish($text, new GenerationResult(
            text: '',
            model: $response->json('model', $this->model),
            inputTokens: (int) $response->json('usage.input_tokens', 0) + (int) $response->json('usage.cache_creation_input_tokens', 0),
            outputTokens: (int) $response->json('usage.output_tokens', 0),
            cacheReadTokens: (int) $response->json('usage.cache_read_input_tokens', 0),
        ));
    }
}
