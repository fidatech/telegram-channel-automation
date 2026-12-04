<?php

namespace App\Services\Publishing;

use App\Enums\ContentStatus;
use App\Enums\PublicationStatus;
use App\Models\MediaAsset;
use App\Models\Publication;
use App\Models\Setting;

/**
 * Decides whether a publication may be sent now. Returns a decision:
 *   ['send', ?MediaAsset]          send (with the image, or text only when the channel allows it)
 *   ['hold', reason]               keep it waiting (re-checked every minute until it is too late)
 *   ['skip', reason]               nothing to do (already published, cancelled…)
 */
class PublicationGate
{
    public function check(Publication $p, bool $now = false): array
    {
        $p->loadMissing(['channel.bot', 'translation', 'contentItem.imagePrompt']);
        $c = $p->channel;

        if (in_array($p->status, [PublicationStatus::Published, PublicationStatus::Cancelled, PublicationStatus::Missed, PublicationStatus::Publishing, PublicationStatus::Uncertain], true)) {
            return ['skip', 'Status is '.$p->status->value];
        }
        if (Setting::get('kill_switch', false)) {
            return ['hold', 'Emergency stop is on'];
        }
        if (Setting::get('publishing_paused', false)) {
            return ['hold', 'Publishing is paused for all channels'];
        }
        if (! $c || ! $c->is_active) {
            return ['hold', 'Channel is not active'];
        }
        if ($c->is_paused) {
            return ['hold', 'Channel is paused'];
        }
        if (! $c->verified_at || ! $c->external_id || ! $c->bot || ! $c->bot->is_active) {
            return ['hold', 'Channel is not verified with an active bot'];
        }
        if (! $now && $p->scheduled_at->isFuture()) {
            return ['skip', 'Not due yet'];
        }
        if ($p->translation?->status !== ContentStatus::Approved) {
            return ['hold', 'Text is not approved yet'];
        }

        $image = MediaAsset::where('content_item_id', $p->content_item_id)->where('variant', 'BASE')
            ->where('status', 'approved')->latest('id')->first();
        $imageRequired = (bool) $p->contentItem?->imagePrompt;
        if ($image || ! $imageRequired) {
            return ['send', $image];
        }

        return match ($c->missing_image_policy) {
            'text_only' => ['send', null],
            'template' => ['hold', 'No approved image (branded templates arrive later)'],
            'reschedule' => ['reschedule', 'No approved image yet'],
            default => ['hold', 'No approved image yet'],
        };
    }
}
