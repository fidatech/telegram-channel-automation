<?php

namespace App\Services\Images\Providers;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;
use App\Services\Images\ProviderException;

class HuggingFaceProvider extends BaseProvider
{
    public function defaultModel(): string
    {
        return 'black-forest-labs/FLUX.1-schnell';
    }

    public function generate(ImageRequest $r): ImageResult
    {
        $base = rtrim($this->provider->endpoint ?: 'https://router.huggingface.co/hf-inference/models', '/');
        $res = $this->send(fn ($http) => $http->withToken($this->key())->withHeaders(['Accept' => 'image/png'])
            ->post($base.'/'.$r->model, ['inputs' => $r->prompt, 'parameters' => array_filter([
                'negative_prompt' => $r->negativePrompt, 'width' => $r->width, 'height' => $r->height,
            ])]));
        if (! str_starts_with((string) $res->header('Content-Type'), 'image/')) {
            throw new ProviderException('Hugging Face: no image in the response', 'invalid');
        }

        return new ImageResult($res->body());
    }
}
