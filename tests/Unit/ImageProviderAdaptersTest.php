<?php

namespace Tests\Unit;

use App\Models\ImageProvider;
use App\Services\Images\ImageRequest;
use App\Services\Images\ProviderException;
use App\Services\Images\ProviderFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImageProviderAdaptersTest extends TestCase
{
    private string $png;

    protected function setUp(): void
    {
        parent::setUp();
        $this->png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    private function make(string $driver, array $attrs = [])
    {
        $p = new ImageProvider($attrs + ['name' => $driver, 'driver' => $driver, 'timeout_seconds' => 30]);
        $p->api_key = 'secret-key';

        return app(ProviderFactory::class)->make($p);
    }

    private function req(string $model = 'm'): ImageRequest
    {
        return new ImageRequest('A brass key', 'text', $model, 1024, 1024);
    }

    public function test_cloudflare(): void
    {
        Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true, 'result' => ['image' => base64_encode($this->png)]])]);
        $r = $this->make('cloudflare', ['settings' => ['account_id' => str_repeat('a', 32)]])->generate($this->req('@cf/black-forest-labs/flux-1-schnell'));
        $this->assertSame($this->png, $r->bytes);
        Http::assertSent(fn (Request $req) => str_contains($req->url(), '/accounts/'.str_repeat('a', 32).'/ai/run/@cf/black-forest-labs/flux-1-schnell')
            && $req->hasHeader('Authorization', 'Bearer secret-key') && $req['steps'] === 4);
    }

    public function test_cloudflare_needs_an_account_id(): void
    {
        $this->expectException(ProviderException::class);
        $this->make('cloudflare')->generate($this->req());
    }

    public function test_together_openai_gemini_huggingface_stability(): void
    {
        Http::fake([
            'api.together.xyz/*' => Http::response(['id' => 't1', 'data' => [['b64_json' => base64_encode($this->png)]]]),
            'api.openai.com/*' => Http::response(['data' => [['b64_json' => base64_encode($this->png)]]]),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'x'], ['inlineData' => ['data' => base64_encode($this->png)]]]]]]]),
            'router.huggingface.co/*' => Http::response($this->png, 200, ['Content-Type' => 'image/png']),
            'api.stability.ai/*' => Http::response($this->png, 200, ['Content-Type' => 'image/png']),
        ]);
        foreach (['together', 'openai', 'gemini', 'huggingface', 'stability'] as $d) {
            $this->assertSame($this->png, $this->make($d)->generate($this->req())->bytes, $d);
        }
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') && $r->hasHeader('x-goog-api-key', 'secret-key'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.openai.com') && $r['model'] === 'm' && str_contains($r['prompt'], 'Avoid: text'));
    }

    public function test_fal_and_replicate_download_only_from_their_own_hosts(): void
    {
        Http::fake([
            'fal.run/*' => Http::response(['images' => [['url' => 'https://v3.fal.media/files/x.png']]]),
            'v3.fal.media/*' => Http::response($this->png),
            'api.replicate.com/*' => Http::response(['id' => 'r1', 'status' => 'succeeded', 'output' => ['https://evil.example.com/x.png']]),
        ]);
        $this->assertSame($this->png, $this->make('fal')->generate($this->req('fal-ai/flux/schnell'))->bytes);
        try {
            $this->make('replicate')->generate($this->req());
            $this->fail('downloaded from a foreign host');
        } catch (ProviderException $e) {
            $this->assertStringContainsString('refusing to download', $e->getMessage());
        }
    }

    public function test_http_errors_are_classified(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()->push(['error' => 'slow down'], 429)->push(['error' => 'bad key'], 401)->push('boom', 503)]);
        $kinds = [];
        foreach (range(1, 3) as $_) {
            try {
                $this->make('openai')->generate($this->req());
            } catch (ProviderException $e) {
                $kinds[] = $e->kind;
            }
        }
        $this->assertSame(['quota', 'auth', 'transient'], $kinds);
    }
}
