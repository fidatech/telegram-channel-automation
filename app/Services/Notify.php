<?php

namespace App\Services;

use App\Models\ImageGenerationTask;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;

/** Admin notifications (panel bell now; Telegram admin alerts arrive with Phase 5). Rate-limited per subject. */
class Notify
{
    public function admins(string $title, string $body, string $color = 'danger', ?string $dedupeKey = null): void
    {
        if ($dedupeKey && ! Cache::add('notify:'.$dedupeKey, 1, now()->addHours(6))) {
            return;
        }
        $users = User::role(['super_admin', 'administrator', 'media_designer'])->where('is_active', true)->get();
        foreach ($users as $u) {
            Notification::make()->title($title)->body($body)->color($color)->sendToDatabase($u);
        }
    }

    public function imageFailure(ImageGenerationTask $task, string $error): void
    {
        $this->admins('Image generation failed', $task->contentItem?->code.': '.mb_substr($error, 0, 200), 'danger',
            'image-fail-'.$task->image_generation_campaign_id);
    }
}
