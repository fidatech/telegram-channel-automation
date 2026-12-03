<?php

namespace App\Jobs;

use App\Services\Images\ImageGenerationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Runs one image task on the "images" queue (separate from publishing, so posts are never delayed). */
class GenerateImageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 20;            // releases for busy slots count as tries; real provider attempts are capped by the service

    public int $timeout = 300;

    public function __construct(public int $taskId) {}

    public function handle(ImageGenerationService $service): void
    {
        $wait = $service->run($this->taskId);
        if ($wait !== null) {
            $this->release($wait);
        }
    }
}
