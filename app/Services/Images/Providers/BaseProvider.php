<?php

namespace App\Services\Images\Providers;

use App\Contracts\ImageGenerationProviderInterface;
use App\Models\ImageProvider;
use App\Services\Images\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

abstract class BaseProvider implements ImageGenerationProviderInterface
{
    /** Hosts the adapter may download result images from (SSRF guard). Suffix match. */
    protected array $downloadHosts = [];

    public function __construct(protected ImageProvider $provider) {}

    protected function key(): string
    {
        $key = (string) $this->provider->api_key;
        if ($key === '') {
            throw new ProviderException($this->provider->name.': no API key saved', 'auth');
        }

        return $key;
    }

    protected function setting(string $name, mixed $default = null): mixed
    {
        return data_get($this->provider->settings, $name, $default);
    }

    protected function http(): PendingRequest
    {
        return Http::timeout(max(10, (int) $this->provider->timeout_seconds))->connectTimeout(15)->acceptJson();
    }

    protected function send(callable $call): \Illuminate\Http\Client\Response
    {
        try {
            $res = $call($this->http());
        } catch (ConnectionException $e) {
            throw new ProviderException($this->provider->name.': '.$e->getMessage(), 'transient');
        }
        if (! $res->successful()) {
            throw ProviderException::fromResponse($res, $this->provider->name);
        }

        return $res;
    }

    protected function decodeBase64(?string $data): string
    {
        $data = preg_replace('/^data:image\/\w+;base64,/', '', (string) $data);
        $bytes = base64_decode($data, true);
        if (! $bytes) {
            throw new ProviderException($this->provider->name.': the response contained no image', 'invalid');
        }

        return $bytes;
    }

    /** Downloads a result URL — only https and only from the provider's own hosts, max 25 MB. */
    protected function download(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $allowed = ($parts['scheme'] ?? '') === 'https'
            && collect($this->downloadHosts)->contains(fn ($h) => $host === $h || str_ends_with($host, '.'.$h));
        if (! $allowed) {
            throw new ProviderException($this->provider->name.": refusing to download from $host", 'invalid');
        }
        try {
            $res = Http::timeout(60)->withOptions(['allow_redirects' => false])->get($url);
        } catch (ConnectionException $e) {
            throw new ProviderException('Download failed: '.$e->getMessage(), 'transient');
        }
        if (! $res->successful() || strlen($res->body()) > 25 * 1024 * 1024) {
            throw new ProviderException('Download failed: HTTP '.$res->status(), 'transient', $res->status());
        }

        return $res->body();
    }
}
