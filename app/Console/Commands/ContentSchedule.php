<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Services\Scheduling\ContentScheduler;
use Illuminate\Console\Command;

class ContentSchedule extends Command
{
    protected $signature = 'content:schedule {--days= : How many days ahead (default: setting, 30)} {--channel= : Channel id} {--dry-run}';

    protected $description = 'Fill every channel\'s daily slots with library content (idempotent)';

    public function handle(ContentScheduler $scheduler): int
    {
        $channel = $this->option('channel') ? Channel::findOrFail($this->option('channel')) : null;
        $promoted = $scheduler->promoteApproved($channel, (bool) $this->option('dry-run'));
        foreach ($promoted as $name => $n) {
            $this->line(($this->option('dry-run') ? '[dry run] ' : '')."Approved posts moved into earlier slots on $name: $n");
        }
        $stats = $scheduler->schedule($this->option('days') !== null ? (int) $this->option('days') : null, $channel, (bool) $this->option('dry-run'));
        $this->info(($this->option('dry-run') ? '[dry run] ' : '')."Scheduled {$stats['created']} posts; {$stats['skipped']} slots were already filled; {$stats['empty']} slots had no eligible content.");
        foreach ($stats['per_channel'] as $name => $n) {
            $this->line("  $name: $n");
        }
        if ($stats['empty']) {
            $this->warn('Some slots are empty: approve more content, or allow scheduling unreviewed content in Settings.');
        }

        return self::SUCCESS;
    }
}
