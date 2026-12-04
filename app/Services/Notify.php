<?php

namespace App\Services;

use App\Models\ImageGenerationTask;
use App\Models\TelegramBot;
use App\Models\User;
use App\Services\Telegram\TelegramClient;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Admin notifications: the panel bell, and a private Telegram message to admins who linked their account
 * (they press Start in the bot; `telegram:link-admins` matches their @username). Rate-limited per subject.
 */
class Notify
{
    public function admins(string $title, string $body, string $color = 'danger', ?string $dedupeKey = null): void
    {
        if ($dedupeKey && ! Cache::add('notify:'.$dedupeKey, 1, now()->addHours(6))) {
            return;
        }
        $users = User::role(['super_admin', 'administrator', 'social_media_manager', 'media_designer'])->where('is_active', true)->get();
        foreach ($users as $u) {
            Notification::make()->title($title)->body($body)->color($color)->sendToDatabase($u);
        }
        $this->telegram($users, $title, $body, $color);
    }

    private function telegram($users, string $title, string $body, string $color): void
    {
        $targets = $users->filter(fn (User $u) => $u->telegram_alerts && $u->telegram_chat_id);
        $bot = TelegramBot::where('is_active', true)->orderBy('id')->first();
        if ($targets->isEmpty() || ! $bot) {
            return;
        }
        $icon = ['danger' => '🔴', 'warning' => '🟠', 'success' => '🟢'][$color] ?? 'ℹ️';
        $text = $icon.' <b>'.e($title).'</b>'."\n".e($body)."\n\n".e(config('app.url')).'/admin';
        foreach ($targets as $u) {
            try {
                (new TelegramClient($bot->token))->sendMessage($u->telegram_chat_id, $text, ['link_preview_options' => ['is_disabled' => true]]);
            } catch (Throwable $e) {
                Log::warning('Telegram admin alert failed', ['user' => $u->id, 'error' => $e->getMessage()]);
            }
        }
    }

    public function imageFailure(ImageGenerationTask $task, string $error): void
    {
        $this->admins('Image generation failed', $task->contentItem?->code.': '.mb_substr($error, 0, 200), 'danger',
            'image-fail-'.$task->image_generation_campaign_id);
    }
}
