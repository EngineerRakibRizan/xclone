<?php

namespace App\Ai\Text;

/**
 * Writes posts with Google Gemini through generateContent.
 */
class GeminiGenerator extends HttpGenerator
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    protected function provider(): string
    {
        return 'Gemini';
    }

    public function generate(GenerationRequest $request): GenerationResult
    {
        $response = $this->request(fn () => $this->http()->withHeaders(['x-goog-api-key' => $this->key])
            ->post(sprintf(self::ENDPOINT, rawurlencode($this->model)), [
                'systemInstruction' => ['parts' => [['text' => Prompts::system()]]],
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => Prompts::user($request)]]],
                ],
                // This limit includes any thinking the model does first.
                'generationConfig' => ['maxOutputTokens' => max(1024, $this->maxTokens)],
            ]));

        if ($blocked = $response->json('promptFeedback.blockReason')) {
            throw new GenerationFailed("Gemini blocked the request: {$blocked}");
        }

        $candidate = $response->json('candidates.0', []);
        $finish = $candidate['finishReason'] ?? 'STOP';

        if (! in_array($finish, ['STOP', 'MAX_TOKENS'], true)) {
            throw new GenerationFailed("Gemini stopped without an answer: {$finish}");
        }

        $text = collect($candidate['content']['parts'] ?? [])
            ->reject(fn ($part) => ! empty($part['thought']))
            ->pluck('text')
            ->implode('');

        // Gemini counts cached tokens inside promptTokenCount, and bills
        // thinking tokens as output.
        $cached = (int) $response->json('usageMetadata.cachedContentTokenCount', 0);

        return $this->finish($text, new GenerationResult(
            text: '',
            model: $response->json('modelVersion', $this->model),
            inputTokens: max(0, (int) $response->json('usageMetadata.promptTokenCount', 0) - $cached),
            outputTokens: (int) $response->json('usageMetadata.candidatesTokenCount', 0) + (int) $response->json('usageMetadata.thoughtsTokenCount', 0),
            cacheReadTokens: $cached,
        ));
    }
}
