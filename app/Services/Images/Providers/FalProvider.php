<?php

namespace App\Services\Images\Providers;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;

class FalProvider extends BaseProvider
{
    protected array $downloadHosts = ['fal.media', 'fal.run', 'fal.ai'];

    public function defaultModel(): string
    {
        return 'fal-ai/flux/schnell';
    }

    public function generate(ImageRequest $r): ImageResult
    {
        $res = $this->send(fn ($http) => $http->withHeaders(['Authorization' => 'Key '.$this->key()])
            ->post('https://fal.run/'.trim($r->model, '/'), [
                'prompt' => $r->prompt,
                'negative_prompt' => $r->negativePrompt,
                'image_size' => ['width' => $r->width, 'height' => $r->height],
                'num_images' => 1,
                'enable_safety_checker' => true,
                'output_format' => 'png',
            ]));
        $url = (string) $res->json('images.0.url');

        return new ImageResult(str_starts_with($url, 'data:') ? $this->decodeBase64($url) : $this->download($url), $res->json('request_id'));
    }
}
