<?php

namespace App\Jobs;

use App\Models\Publication;
use App\Services\Publishing\TelegramPublisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Publishes one post on the "publishing" queue (kept apart from image jobs so posts are never delayed). */
class PublishTelegramPostJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    public int $timeout = 120;

    public function __construct(public int $publicationId, public bool $now = false) {}

    public function handle(TelegramPublisher $publisher): void
    {
        $p = Publication::find($this->publicationId);
        if (! $p) {
            return;
        }
        $wait = $publisher->publish($p, $this->now);
        Cache::forget('pub-dispatched-'.$p->id);
        if ($wait !== null) {
            $this->release($wait);
        }
    }
}
