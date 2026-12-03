<?php

namespace App\Services\Images\Providers;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;

/** OpenAI Images API, and any OpenAI-compatible endpoint (set the endpoint to its /v1/images/generations URL). */
class OpenAiProvider extends BaseProvider
{
    protected array $downloadHosts = ['openai.com', 'blob.core.windows.net'];

    public function defaultModel(): string
    {
        return 'gpt-image-1';
    }

    public function generate(ImageRequest $r): ImageResult
    {
        $size = $r->width === $r->height ? '1024x1024' : ($r->width > $r->height ? '1536x1024' : '1024x1536');
        $body = ['model' => $r->model, 'prompt' => $r->promptWithAvoid(), 'size' => $this->setting('size', $size), 'n' => 1];
        if ($q = $this->setting('quality')) {
            $body['quality'] = $q;
        }
        $res = $this->send(fn ($http) => $http->withToken($this->key())->post($this->provider->endpoint ?: 'https://api.openai.com/v1/images/generations', $body));
        $data = $res->json('data.0');

        return new ImageResult(isset($data['b64_json']) ? $this->decodeBase64($data['b64_json']) : $this->download((string) ($data['url'] ?? '')));
    }
}
