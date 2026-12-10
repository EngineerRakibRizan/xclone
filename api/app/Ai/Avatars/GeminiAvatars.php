<?php

namespace App\Ai\Avatars;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Makes profile pictures with Google's Gemini image models, using the same
 * key that writes the posts.
 *
 * Google has two ways in: the newer Interactions API and the older
 * generateContent. The newer one is tried first and the older one if that
 * is refused, and the picture is looked for wherever it sits in the answer,
 * so a change of shape on Google's side does not stop the photos.
 */
class GeminiAvatars implements AvatarGenerator
{
    private const INTERACTIONS = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    private const GENERATE_CONTENT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public function __construct(private ?string $key, private string $model, private ?string $size = null) {}

    public function ready(): bool
    {
        return filled($this->key);
    }

    public function generate(string $prompt): string
    {
        if (! $this->ready()) {
            throw new AvatarUnavailable('Save a Gemini key in Settings first.');
        }

        $first = $this->send(self::INTERACTIONS, [
            'model' => $this->model,
            'input' => [['type' => 'text', 'text' => $prompt]],
            'response_format' => array_filter(['type' => 'image', 'mime_type' => 'image/jpeg', 'aspect_ratio' => '1:1', 'image_size' => $this->size]),
        ]);

        if ($first->successful() && ($image = self::findImage($first->json() ?? []))) {
            return $image;
        }

        // A wrong key, no billing or a rate limit will be the same on the other route.
        if (in_array($first->status(), [401, 403, 429], true)) {
            throw self::failure($first);
        }

        $second = $this->send(sprintf(self::GENERATE_CONTENT, rawurlencode($this->model)), [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => ['responseModalities' => ['IMAGE'], 'imageConfig' => array_filter(['aspectRatio' => '1:1', 'imageSize' => $this->size])],
        ]);

        if ($second->successful() && ($image = self::findImage($second->json() ?? []))) {
            return $image;
        }

        // Report whichever answer says more about what went wrong.
        throw self::failure($second->successful() && ! $first->successful() ? $first : $second);
    }

    private function send(string $url, array $body): Response
    {
        try {
            return Http::timeout(120)->withHeaders(['x-goog-api-key' => $this->key])->post($url, $body);
        } catch (ConnectionException $e) {
            throw new AvatarUnavailable('Could not reach Gemini: '.$e->getMessage(), busy: true);
        }
    }

    private static function failure(Response $response): AvatarUnavailable
    {
        $json = $response->json() ?? [];
        $reason = $json['error']['message']
            ?? $json['promptFeedback']['blockReason']
            ?? $json['candidates'][0]['finishReason']
            ?? ($response->successful() ? 'the answer had no picture in it' : 'HTTP '.$response->status());

        return new AvatarUnavailable('Gemini did not return a picture: '.mb_substr((string) $reason, 0, 300), busy: in_array($response->status(), [429, 500, 503], true));
    }

    /**
     * Finds the picture anywhere in an answer: a long base64 string that
     * really decodes to an image, whatever it is called and however deep.
     */
    public static function findImage(array $json): ?string
    {
        foreach ($json as $value) {
            if (is_array($value)) {
                if ($found = self::findImage($value)) {
                    return $found;
                }
            } elseif (is_string($value) && strlen($value) > 2000 && ! str_contains($value, ' ')) {
                $bytes = base64_decode($value, true);

                if ($bytes !== false && @getimagesizefromstring($bytes) !== false) {
                    return $bytes;
                }
            }
        }

        return null;
    }
}
