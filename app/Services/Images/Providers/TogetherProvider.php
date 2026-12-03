<?php

namespace App\Services\Images\Providers;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;

class TogetherProvider extends BaseProvider
{
    protected array $downloadHosts = ['together.ai', 'together.xyz'];

    public function defaultModel(): string
    {
        return 'black-forest-labs/FLUX.1-schnell-Free';
    }

    public function generate(ImageRequest $r): ImageResult
    {
        $res = $this->send(fn ($http) => $http->withToken($this->key())->post($this->provider->endpoint ?: 'https://api.together.xyz/v1/images/generations', [
            'model' => $r->model,
            'prompt' => $r->prompt,
            'negative_prompt' => $r->negativePrompt,
            'width' => $r->width,
            'height' => $r->height,
            'steps' => (int) $this->setting('steps', 4),
            'n' => 1,
            'response_format' => 'base64',
        ]));
        $data = $res->json('data.0');

        return new ImageResult(isset($data['b64_json']) ? $this->decodeBase64($data['b64_json']) : $this->download((string) ($data['url'] ?? '')), $res->json('id'));
    }
}
