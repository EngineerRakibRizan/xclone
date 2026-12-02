<?php

namespace App\Ai\Text;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Shared plumbing for the hosted providers: one request, consistent errors.
 */
abstract class HttpGenerator implements TextGenerator
{
    public function __construct(
        protected ?string $key,
        protected string $model,
        protected int $maxTokens = 220,
        protected int $timeout = 25,
    ) {}

    /** The provider's name, for error messages. */
    abstract protected function provider(): string;

    /**
     * Retries when the provider is busy or unreachable. A refused request
     * (bad key, unknown model) is not retried: it would fail the same way.
     */
    protected function http(): PendingRequest
    {
        return Http::timeout($this->timeout)->retry(2, 500, function (Throwable $e) {
            return $e instanceof ConnectionException
                || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->status() >= 500));
        }, throw: false);
    }

    /** @param Closure(): Response $send */
    protected function request(Closure $send): Response
    {
        if (empty($this->key)) {
            throw new GenerationFailed("No {$this->provider()} API key is set.");
        }

        try {
            $response = $send();
        } catch (ConnectionException $e) {
            throw new GenerationFailed("Could not reach {$this->provider()}: ".$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            $detail = $response->json('error.message') ?? 'no detail';

            throw new GenerationFailed("{$this->provider()} returned HTTP {$response->status()}: {$detail}");
        }

        return $response;
    }

    protected function finish(string $text, GenerationResult $withoutText): GenerationResult
    {
        if (trim($text) === '') {
            throw new GenerationFailed("{$this->provider()} returned no text.");
        }

        return new GenerationResult(
            text: self::tidy($text),
            model: $withoutText->model,
            inputTokens: $withoutText->inputTokens,
            outputTokens: $withoutText->outputTokens,
            cacheReadTokens: $withoutText->cacheReadTokens,
        );
    }

    /** Models sometimes wrap a post in quotes despite being told not to. */
    protected static function tidy(string $text): string
    {
        $text = trim($text);

        if (mb_strlen($text) > 1 && in_array(mb_substr($text, 0, 1), ['"', '“'], true) && in_array(mb_substr($text, -1), ['"', '”'], true)) {
            $text = mb_substr($text, 1, -1);
        }

        return trim($text);
    }
}
