<?php

namespace App\Services\Images\Providers;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;
use App\Services\Images\ProviderException;

/** Cloudflare Workers AI. Needs settings.account_id and an API token with Workers AI permission. */
class CloudflareProvider extends BaseProvider
{
    public function defaultModel(): string
    {
        return '@cf/black-forest-labs/flux-1-schnell';
    }

    public function generate(ImageRequest $r): ImageResult
    {
        $account = $this->setting('account_id');
        if (! $account || ! preg_match('/^[a-f0-9]{32}$/i', $account)) {
            throw new ProviderException('Cloudflare: set the 32-character Account ID in the provider settings', 'auth');
        }
        $url = "https://api.cloudflare.com/client/v4/accounts/$account/ai/run/".ltrim($r->model, '/');
        $body = ['prompt' => mb_substr($r->promptWithAvoid(), 0, 2048), 'steps' => (int) $this->setting('steps', 4)];
        if ($r->seed !== null) {
            $body['seed'] = $r->seed;
        }
        $res = $this->send(fn ($http) => $http->withToken($this->key())->post($url, $body));

        // FLUX returns JSON with base64; some models (SDXL) return raw image bytes.
        if (str_starts_with((string) $res->header('Content-Type'), 'image/')) {
            return new ImageResult($res->body());
        }

        return new ImageResult($this->decodeBase64($res->json('result.image')));
    }
}
