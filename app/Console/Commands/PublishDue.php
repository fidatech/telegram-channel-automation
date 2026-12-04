<?php

namespace App\Console\Commands;

use App\Enums\PublicationStatus;
use App\Jobs\PublishTelegramPostJob;
use App\Models\AuditLog;
use App\Models\Publication;
use App\Models\Setting;
use App\Services\Notify;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Runs every minute:
 *  - queues posts whose time has come (and held posts still inside the grace period, to re-check them)
 *  - posts more than the grace period late (server was down, never approved…) become "missed": they are NOT sent
 *    in a burst; their topics return to the library for later slots
 *  - posts stuck in "publishing" for 10 minutes (worker killed mid-send) become "uncertain" for an admin to check
 */
class PublishDue extends Command
{
    protected $signature = 'content:publish-due';

    protected $description = 'Queue due posts, mark missed ones, and flag stuck sends';

    public function handle(Notify $notify): int
    {
        $grace = (int) Setting::get('publish_grace_minutes', 30);
        $now = now();

        $missed = Publication::whereIn('status', [PublicationStatus::Scheduled->value, PublicationStatus::Held->value])
            ->where('scheduled_at', '<', $now->copy()->subMinutes($grace))->get();
        foreach ($missed as $p) {
            $p->update(['status' => PublicationStatus::Missed, 'hold_reason' => trim(($p->hold_reason ? $p->hold_reason.' — ' : '').'not sent in time; topic returned to the library')]);
        }
        if ($missed->isNotEmpty()) {
            AuditLog::record('publications.missed', null, ['count' => $missed->count()]);
        }

        $stuck = Publication::where('status', PublicationStatus::Publishing->value)
            ->where('publishing_started_at', '<', $now->copy()->subMinutes(10))->get();
        foreach ($stuck as $p) {
            $p->update(['status' => PublicationStatus::Uncertain, 'last_error' => 'The send was interrupted; check the channel.']);
            $notify->admins('Check a post on '.$p->channel->name, $p->contentItem->code.' was interrupted while sending. Mark it published or send it again.', 'danger', 'uncertain-'.$p->id);
        }

        $due = Publication::whereIn('status', [PublicationStatus::Scheduled->value, PublicationStatus::Held->value])
            ->where('scheduled_at', '<=', $now)->orderBy('scheduled_at')->limit(50)->pluck('id');
        $queued = 0;
        foreach ($due as $id) {
            if (Cache::add('pub-dispatched-'.$id, 1, now()->addMinutes(5))) {
                PublishTelegramPostJob::dispatch($id)->onQueue('publishing');
                $queued++;
            }
        }
        if ($queued || $missed->isNotEmpty() || $stuck->isNotEmpty()) {
            $this->line("Queued $queued, missed {$missed->count()}, uncertain {$stuck->count()}.");
        }

        return self::SUCCESS;
    }
}
