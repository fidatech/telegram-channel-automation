<?php

namespace App\Services\Images\Providers;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;
use App\Services\Images\ProviderException;

/** Google Gemini image models through the Gemini API (generateContent). Image models need a paid tier. */
class GeminiProvider extends BaseProvider
{
    public function defaultModel(): string
    {
        return 'gemini-2.5-flash-image';
    }

    public function generate(ImageRequest $r): ImageResult
    {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($r->model).':generateContent';
        $res = $this->send(fn ($http) => $http->withHeaders(['x-goog-api-key' => $this->key()])->post($url, [
            'contents' => [['parts' => [['text' => $r->promptWithAvoid()]]]],
            'generationConfig' => ['responseModalities' => ['IMAGE'], 'imageConfig' => ['aspectRatio' => $r->aspectRatio]],
        ]));
        foreach ((array) $res->json('candidates.0.content.parts') as $part) {
            if (isset($part['inlineData']['data'])) {
                return new ImageResult($this->decodeBase64($part['inlineData']['data']));
            }
        }
        $reason = $res->json('candidates.0.finishReason') ?? $res->json('promptFeedback.blockReason') ?? 'no image returned';
        throw new ProviderException("Gemini: $reason", 'content');
    }
}
