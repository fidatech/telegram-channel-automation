<?php

namespace App\Services\Images;

use App\Contracts\ImageGenerationProviderInterface;
use App\Models\ImageProvider;
use InvalidArgumentException;

class ProviderFactory
{
    public const DRIVERS = [
        'cloudflare' => [Providers\CloudflareProvider::class, 'Cloudflare Workers AI'],
        'aihorde' => [Providers\AiHordeProvider::class, 'AI Horde (free, volunteer network)'],
        'together' => [Providers\TogetherProvider::class, 'Together AI'],
        'fal' => [Providers\FalProvider::class, 'fal.ai'],
        'openai' => [Providers\OpenAiProvider::class, 'OpenAI Images (or OpenAI-compatible)'],
        'gemini' => [Providers\GeminiProvider::class, 'Google Gemini'],
        'replicate' => [Providers\ReplicateProvider::class, 'Replicate'],
        'huggingface' => [Providers\HuggingFaceProvider::class, 'Hugging Face Inference'],
        'stability' => [Providers\StabilityProvider::class, 'Stability AI'],
        'fake' => [Providers\FakeProvider::class, 'Test provider (offline, draws placeholder images)'],
    ];

    public function make(ImageProvider $provider): ImageGenerationProviderInterface
    {
        $class = self::DRIVERS[$provider->driver][0] ?? null;
        if (! $class) {
            throw new InvalidArgumentException("No adapter for driver {$provider->driver}");
        }

        return new $class($provider);
    }

    public static function options(): array
    {
        return collect(self::DRIVERS)->map(fn ($d) => $d[1])
            ->when(app()->isProduction(), fn ($c) => $c->except('fake'))->all();
    }
}
