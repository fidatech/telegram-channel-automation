<?php

namespace App\Services\Images;

final class ImageRequest
{
    public function __construct(
        public readonly string $prompt,
        public readonly ?string $negativePrompt,
        public readonly string $model,
        public readonly int $width = 1024,
        public readonly int $height = 1024,
        public readonly string $aspectRatio = '1:1',
        public readonly ?int $seed = null,
    ) {}

    /** Prompt with the negative prompt folded in, for APIs that have no separate field. */
    public function promptWithAvoid(): string
    {
        return $this->negativePrompt ? $this->prompt."\n\nAvoid: ".$this->negativePrompt : $this->prompt;
    }
}
