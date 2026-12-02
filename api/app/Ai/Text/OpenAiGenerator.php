<?php

namespace App\Ai\Text;

/**
 * Writes posts with OpenAI through the Responses API.
 */
class OpenAiGenerator extends HttpGenerator
{
    private const ENDPOINT = 'https://api.openai.com/v1/responses';

    protected function provider(): string
    {
        return 'OpenAI';
    }

    public function generate(GenerationRequest $request): GenerationResult
    {
        $response = $this->request(fn () => $this->http()->withToken($this->key)
            ->post(self::ENDPOINT, [
                'model' => $this->model,
                'instructions' => Prompts::system(),
                'input' => Prompts::user($request),
                // This limit includes any reasoning the model does first,
                // so it is set well above the length of a post.
                'max_output_tokens' => max(1024, $this->maxTokens),
                'store' => false,
            ]));

        if ($response->json('status') === 'incomplete') {
            throw new GenerationFailed('OpenAI stopped early: '.($response->json('incomplete_details.reason') ?? 'unknown reason'));
        }

        $text = '';
        foreach ($response->json('output', []) as $item) {
            if (($item['type'] ?? null) !== 'message') {
                continue;
            }
            foreach ($item['content'] ?? [] as $part) {
                if (($part['type'] ?? null) === 'refusal') {
                    throw new GenerationFailed('The model declined to write this text.');
                }
                if (($part['type'] ?? null) === 'output_text') {
                    $text .= $part['text'] ?? '';
                }
            }
        }

        // OpenAI counts cached tokens inside input_tokens.
        $cached = (int) $response->json('usage.input_tokens_details.cached_tokens', 0);

        return $this->finish($text, new GenerationResult(
            text: '',
            model: $response->json('model', $this->model),
            inputTokens: max(0, (int) $response->json('usage.input_tokens', 0) - $cached),
            outputTokens: (int) $response->json('usage.output_tokens', 0),
            cacheReadTokens: $cached,
        ));
    }
}
