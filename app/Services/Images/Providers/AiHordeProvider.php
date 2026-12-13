<?php

namespace App\Services\Images\Providers;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;
use App\Services\Images\ProviderException;

/**
 * AI Horde (aihorde.net): a free, volunteer-run Stable Diffusion network. Works without an account using the
 * anonymous key; a free registered key (aihorde.net/register) gets higher priority and larger images.
 *
 * The API is asynchronous: submit, poll /check until done, then read /status. Requests still queued at the
 * provider timeout are cancelled (so volunteers don't render an image nobody collects) and retried later.
 */
class AiHordeProvider extends BaseProvider
{
    public const API = 'https://aihorde.net/api/v2';

    public const ANONYMOUS_KEY = '0000000000';

    private const CLIENT_AGENT = 'mind-studio-automation:1.0:github.com/fidatech/telegram-channel-automation';

    protected array $downloadHosts = ['r2.cloudflarestorage.com', 'aihorde.net'];

    public function defaultModel(): string
    {
        return 'AlbedoBase XL (SDXL)';
    }

    public function generate(ImageRequest $r): ImageResult
    {
        $key = trim((string) $this->provider->api_key) ?: self::ANONYMOUS_KEY;
        $anonymous = $key === self::ANONYMOUS_KEY;
        [$w, $h] = self::fitSize($r->width, $r->height, $anonymous ? 576 : (int) $this->setting('max_side', 1024));

        $prompt = mb_substr($r->prompt, 0, 1500);
        if ($r->negativePrompt) {
            $prompt .= ' ### '.mb_substr($r->negativePrompt, 0, 500); // Horde's separator for the negative prompt
        }
        $params = [
            'width' => $w, 'height' => $h, 'n' => 1,
            'steps' => (int) $this->setting('steps', 25),
            'cfg_scale' => (float) $this->setting('cfg_scale', 6),
            'sampler_name' => (string) $this->setting('sampler', 'k_euler_a'),
        ];
        if ($r->seed !== null) {
            $params['seed'] = (string) $r->seed;
        }
        $body = ['prompt' => $prompt, 'params' => $params, 'nsfw' => false, 'censor_nsfw' => true, 'r2' => false, 'shared' => false];
        if (strcasecmp(trim($r->model), 'any') !== 0) {
            $body['models'] = [$r->model];
        }

        $headers = ['apikey' => $key, 'Client-Agent' => self::CLIENT_AGENT];
        $id = $this->send(fn ($http) => $http->withHeaders($headers)->post(self::API.'/generate/async', $body))->json('id');
        if (! $id) {
            throw new ProviderException('AI Horde: the request was not accepted', 'invalid');
        }

        $wait = max(30, min((int) $this->provider->timeout_seconds ?: 270, 270)); // the image job allows 300 s
        $poll = max(0, (int) $this->setting('poll_seconds', 5));
        $deadline = microtime(true) + $wait;
        while (true) {
            if ($poll) {
                sleep($poll);
            }
            $check = $this->send(fn ($http) => $http->withHeaders($headers)->get(self::API."/generate/check/$id"))->json();
            if (! empty($check['faulted'])) {
                throw new ProviderException('AI Horde: a worker failed while drawing the image', 'transient');
            }
            if (($check['is_possible'] ?? true) === false) {
                $this->cancel($id, $headers);
                throw new ProviderException("AI Horde: no worker currently serves model \"{$r->model}\" at {$w}×{$h}. Choose another model or enter \"any\".", 'invalid');
            }
            if (! empty($check['done'])) {
                break;
            }
            if (microtime(true) >= $deadline) {
                $this->cancel($id, $headers);
                $pos = $check['queue_position'] ?? '?';
                throw new ProviderException("AI Horde: still queued (position $pos) after {$wait}s; it will be retried."
                    .($anonymous ? ' A free AI Horde API key gets much higher priority.' : ''), 'transient');
            }
        }

        $gen = $this->send(fn ($http) => $http->withHeaders($headers)->get(self::API."/generate/status/$id"))->json('generations.0');
        if (! $gen || empty($gen['img'])) {
            throw new ProviderException('AI Horde: finished without an image', 'transient');
        }
        if (! empty($gen['censored'])) {
            throw new ProviderException('AI Horde: the image was blocked by the safety filter; adjust the prompt', 'content');
        }
        $bytes = str_starts_with($gen['img'], 'https://') ? $this->download($gen['img']) : $this->decodeBase64($gen['img']);

        return new ImageResult($bytes, $id, 0.0);
    }

    /** Scale to fit $max on the longer side, keeping the ratio, in multiples of 64 (Horde's requirement). */
    public static function fitSize(int $w, int $h, int $max): array
    {
        $max = max(256, $max);
        $scale = min(1, $max / max($w, $h, 1));
        $snap = fn ($v) => max(64, (int) floor($v * $scale / 64) * 64);

        return [$snap($w), $snap($h)];
    }

    private function cancel(string $id, array $headers): void
    {
        try {
            $this->http()->withHeaders($headers)->delete(self::API."/generate/status/$id");
        } catch (\Throwable) {
            // best effort
        }
    }
}
