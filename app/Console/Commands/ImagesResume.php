<?php

namespace App\Console\Commands;

use App\Models\ImageGenerationCampaign;
use App\Services\Images\ImageGenerationService;
use Illuminate\Console\Command;

class ImagesResume extends Command
{
    protected $signature = 'images:resume {--failed : Also retry failed tasks}';

    protected $description = 'Re-queue tasks that waited for quota/budget (and optionally failed ones) in running campaigns';

    public function handle(ImageGenerationService $service): int
    {
        $n = 0;
        foreach (ImageGenerationCampaign::where('status', 'running')->orWhere(fn ($q) => $q->where('status', 'completed')->whereHas('tasks', fn ($t) => $t->where('status', 'waiting_quota')))->get() as $c) {
            $c->update(['status' => 'running']);
            $n += $service->dispatchPending($c, ['waiting_quota']);
            if ($this->option('failed')) {
                $n += $service->retryFailed($c);
            }
        }
        $this->info("$n tasks queued.");

        return self::SUCCESS;
    }
}
