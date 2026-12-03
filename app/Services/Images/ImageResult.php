<?php

namespace App\Services\Images;

final class ImageResult
{
    public function __construct(
        public readonly string $bytes,
        public readonly ?string $requestId = null,
        public readonly ?float $reportedCost = null,
    ) {}
}
