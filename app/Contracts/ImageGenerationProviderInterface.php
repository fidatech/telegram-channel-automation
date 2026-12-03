<?php

namespace App\Contracts;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;

/**
 * One adapter per image API. Adapters only translate a request into the provider's HTTP call and return the
 * image bytes; quotas, budgets, retries, fallback and storage are handled by ImageGenerationService.
 */
interface ImageGenerationProviderInterface
{
    /** @throws \App\Services\Images\ProviderException */
    public function generate(ImageRequest $request): ImageResult;

    /** Default model id when the provider record has none. */
    public function defaultModel(): string;
}
