<?php

namespace App\Services\Publishing;

use App\Enums\PublicationStatus;
use App\Models\AuditLog;
use App\Models\MediaAsset;
use App\Models\Publication;
use App\Models\PublicationAttempt;
use App\Models\Setting;
use App\Services\Notify;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramException;
use Illuminate\Support\Facades\Storage;

/**
 * Sends one publication to its Telegram channel, exactly once.
 *
 * - The row is claimed (scheduled/held → publishing) with a conditional UPDATE, so two workers can never send it.
 * - Post fits a photo caption (1,024) → photo + caption. Longer → text with the image as a large preview above it
 *   (one message, up to 4,096). No image → text.
 * - A timeout after the request may have reached Telegram → "uncertain": never retried automatically; an admin
 *   checks the channel and marks it published or sends it again.
 */
class TelegramPublisher
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private PublicationGate $gate, private TelegramHtmlRenderer $renderer, private Notify $notify) {}

    /** @return int|null seconds after which to try again, or null when finished for now */
    public function publish(Publication $p, bool $now = false): ?int
    {
        $p->refresh();
        [$decision, $detail] = $this->gate->check($p, $now);
        if ($decision === 'skip') {
            return null;
        }
        if ($decision === 'hold') {
            $p->update(['status' => PublicationStatus::Held, 'hold_reason' => $detail]);
            $this->notify->admins('Post held: '.$p->channel->name, "{$p->contentItem->code}: $detail", 'warning',
                'held-'.$p->channel_id.'-'.md5($detail).'-'.now()->toDateString());

            return null;
        }
        if ($decision === 'reschedule') {
            $p->update(['status' => PublicationStatus::Scheduled, 'scheduled_at' => $p->scheduled_at->addDay(), 'hold_reason' => $detail.' — moved one day']);

            return null;
        }
        /** @var MediaAsset|null $image */
        $image = $detail;

        $claimed = Publication::whereKey($p->id)
            ->whereIn('status', [PublicationStatus::Scheduled->value, PublicationStatus::Held->value])
            ->update(['status' => PublicationStatus::Publishing->value, 'publishing_started_at' => now(), 'hold_reason' => null, 'attempts' => $p->attempts + 1]);
        if (! $claimed) {
            return null;
        }
        $p->refresh();

        $channel = $p->channel;
        $client = new TelegramClient($channel->bot->token);
        $html = $this->renderer->render($p->translation, $channel->signature);
        $fits = $this->renderer->visibleLength($html) <= (int) Setting::get('telegram_caption_limit', 1024);
        $started = microtime(true);
        try {
            if ($image && $fits) {
                $mode = 'photo';
                $fileId = $image->telegram_file_ids[$channel->bot->id] ?? null;
                $result = $client->sendPhoto($channel->external_id, $fileId ?: Storage::disk($image->disk)->path($image->path), $html);
                $this->rememberFileId($image, $channel->bot->id, $result);
            } elseif ($image) {
                $mode = 'preview';
                $result = $client->sendMessage($channel->external_id, $html, ['link_preview_options' => [
                    'url' => $image->url(), 'prefer_large_media' => true, 'show_above_text' => true,
                ]]);
            } else {
                $mode = 'text';
                $result = $client->sendMessage($channel->external_id, $html, ['link_preview_options' => ['is_disabled' => true]]);
            }
        } catch (TelegramException $e) {
            return $this->failed($p, $e, (int) ((microtime(true) - $started) * 1000));
        }

        $p->update([
            'status' => PublicationStatus::Published, 'published_at' => now(), 'external_id' => (string) ($result['message_id'] ?? ''),
            'send_mode' => $mode, 'rendered_text' => $html, 'last_error' => null,
        ]);
        $this->attempt($p, 'send', 'success', null, ['message_id' => $result['message_id'] ?? null, 'mode' => $mode], $started);
        $p->contentItem->forceFill(['last_published_at' => now(), 'publish_count' => $p->contentItem->publish_count + 1])->saveQuietly();

        return null;
    }

    private function failed(Publication $p, TelegramException $e, int $ms): ?int
    {
        $this->attempt($p, 'send', $e->kind === 'uncertain' ? 'uncertain' : 'failed', $e, null, microtime(true) - $ms / 1000);
        $code = $p->contentItem->code;
        switch ($e->kind) {
            case 'uncertain':
                $p->update(['status' => PublicationStatus::Uncertain, 'last_error' => $e->getMessage()]);
                $this->notify->admins('Check a post on '.$p->channel->name, "$code timed out after sending; Telegram may have posted it. Open Scheduled posts → Uncertain and mark it published or send it again.", 'danger', 'uncertain-'.$p->id);

                return null;
            case 'rate_limit':
                $p->update(['status' => PublicationStatus::Scheduled, 'attempts' => max(0, $p->attempts - 1), 'last_error' => $e->getMessage()]);

                return max(1, (int) $e->retryAfter);
            case 'not_sent':
            case 'server':
                if ($p->attempts < self::MAX_ATTEMPTS) {
                    $p->update(['status' => PublicationStatus::Scheduled, 'last_error' => $e->getMessage()]);

                    return [30, 120, 300][$p->attempts - 1] ?? 300;
                }
                // fall through
            default:
                $p->update(['status' => PublicationStatus::Failed, 'last_error' => $e->getMessage()]);
                $this->notify->admins('Post failed on '.$p->channel->name, "$code: ".$e->getMessage(), 'danger', 'failed-'.$p->channel_id.'-'.md5($e->getMessage()));

                return null;
        }
    }

    /** Re-renders a published post and updates it on Telegram (after a text correction). */
    public function edit(Publication $p): void
    {
        $channel = $p->channel;
        $client = new TelegramClient($channel->bot->token);
        $html = $this->renderer->render($p->translation->fresh(), $channel->signature);
        $started = microtime(true);
        try {
            $p->send_mode === 'photo'
                ? $client->editMessageCaption($channel->external_id, (int) $p->external_id, $html)
                : $client->editMessageText($channel->external_id, (int) $p->external_id, $html,
                    $p->send_mode === 'preview' ? ['link_preview_options' => ['url' => $p->contentItem->baseImage?->url(), 'prefer_large_media' => true, 'show_above_text' => true]] : ['link_preview_options' => ['is_disabled' => true]]);
        } catch (TelegramException $e) {
            if (! str_contains($e->getMessage(), 'message is not modified')) {
                $this->attempt($p, 'edit', 'failed', $e, null, $started);
                throw $e;
            }
        }
        $p->update(['rendered_text' => $html, 'edited_at' => now()]);
        $this->attempt($p, 'edit', 'success', null, null, $started);
        AuditLog::record('publication.edited', $p);
    }

    public function delete(Publication $p): void
    {
        $client = new TelegramClient($p->channel->bot->token);
        $started = microtime(true);
        try {
            $client->deleteMessage($p->channel->external_id, (int) $p->external_id);
        } catch (TelegramException $e) {
            $this->attempt($p, 'delete', 'failed', $e, null, $started);
            throw $e;
        }
        $this->attempt($p, 'delete', 'success', null, null, $started);
        $p->update(['status' => PublicationStatus::Cancelled, 'slot_key' => null, 'hold_reason' => 'Deleted from Telegram']);
        AuditLog::record('publication.deleted_from_telegram', $p);
    }

    private function rememberFileId(MediaAsset $image, int $botId, array $result): void
    {
        $sizes = $result['photo'] ?? [];
        $largest = end($sizes);
        if (! empty($largest['file_id'])) {
            $ids = $image->telegram_file_ids ?? [];
            $ids[$botId] = $largest['file_id'];
            $image->forceFill(['telegram_file_ids' => $ids])->saveQuietly();
        }
    }

    private function attempt(Publication $p, string $action, string $outcome, ?TelegramException $e, ?array $response, float $started): void
    {
        PublicationAttempt::create([
            'publication_id' => $p->id,
            'action' => $action,
            'outcome' => $outcome,
            'http_status' => $e?->httpStatus,
            'error' => $e?->getMessage(),
            'response' => $response,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }
}
