<?php

namespace App\Services\Images\Providers;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;
use App\Services\Images\ProviderException;

class ReplicateProvider extends BaseProvider
{
    protected array $downloadHosts = ['replicate.delivery', 'replicate.com'];

    public function defaultModel(): string
    {
        return 'black-forest-labs/flux-schnell';
    }

    public function generate(ImageRequest $r): ImageResult
    {
        $res = $this->send(fn ($http) => $http->withToken($this->key())->withHeaders(['Prefer' => 'wait'])
            ->post('https://api.replicate.com/v1/models/'.trim($r->model, '/').'/predictions', [
                'input' => ['prompt' => $r->prompt, 'aspect_ratio' => $r->aspectRatio, 'output_format' => 'png', 'num_outputs' => 1],
            ]));
        $out = $res->json('output');
        $url = is_array($out) ? ($out[0] ?? null) : $out;
        if (! $url) {
            throw new ProviderException('Replicate: prediction not finished ('.$res->json('status').')', 'transient');
        }

        return new ImageResult($this->download($url), $res->json('id'));
    }
}
