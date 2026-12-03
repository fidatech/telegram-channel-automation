<?php

namespace App\Services\Images\Providers;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;

/** Stability AI Stable Image API. Model = endpoint name: core, ultra or sd3. */
class StabilityProvider extends BaseProvider
{
    public function defaultModel(): string
    {
        return 'core';
    }

    public function generate(ImageRequest $r): ImageResult
    {
        $endpoint = preg_replace('/[^a-z0-9-]/', '', strtolower($r->model)) ?: 'core';
        $res = $this->send(fn ($http) => $http->withToken($this->key())->withHeaders(['Accept' => 'image/*'])->asMultipart()
            ->post("https://api.stability.ai/v2beta/stable-image/generate/$endpoint", [
                ['name' => 'prompt', 'contents' => $r->prompt],
                ['name' => 'negative_prompt', 'contents' => (string) $r->negativePrompt],
                ['name' => 'aspect_ratio', 'contents' => $r->aspectRatio],
                ['name' => 'output_format', 'contents' => 'png'],
            ]));

        return new ImageResult($res->body());
    }
}
