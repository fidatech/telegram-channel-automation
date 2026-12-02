<?php

namespace App\Services\Content;

use App\Enums\ContentStatus;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\ContentTranslation;
use App\Models\Language;

/** Maps the flat admin form (ps_title, da_body, img_prompt…) to the item, its translations and image prompt. */
class ContentFormData
{
    private const LANG_FIELDS = ['title', 'hook', 'body', 'takeaway', 'call_to_action', 'hashtags', 'status'];

    public static function fill(ContentItem $item, array $data): array
    {
        foreach (['PS', 'DA'] as $suffix) {
            $p = strtolower($suffix).'_';
            $t = $item->translation($suffix);
            foreach (self::LANG_FIELDS as $f) {
                $data[$p.$f] = $t?->{$f} instanceof ContentStatus ? $t->{$f}->value : $t?->{$f};
            }
            $data[$p.'code'] = $t?->code;
            $data[$p.'words'] = $t?->word_count;
        }
        $img = $item->imagePrompt;
        $data += [
            'img_prompt' => $img?->prompt, 'img_negative' => $img?->negative_prompt, 'img_style' => $img?->visual_style,
            'img_ratio' => $img?->aspect_ratio ?? '1:1', 'img_resolution' => $img?->resolution ?? '1080x1080', 'img_alt' => $img?->alt_text,
        ];

        return $data;
    }

    /** @return array{0: array, 1: array} item attributes, related fields */
    public static function split(array $data): array
    {
        $rest = [];
        foreach ($data as $k => $v) {
            if (preg_match('/^(ps|da|img)_/', $k)) {
                $rest[$k] = $v;
                unset($data[$k]);
            }
        }

        return [$data, $rest];
    }

    public static function saveRelated(ContentItem $item, array $rest): void
    {
        foreach (['PS', 'DA'] as $suffix) {
            $p = strtolower($suffix).'_';
            if (blank($rest[$p.'title'] ?? null) && blank($rest[$p.'body'] ?? null)) {
                continue;
            }
            $lang = Language::where('suffix', $suffix)->firstOrFail();
            $t = ContentTranslation::firstOrNew(['content_item_id' => $item->id, 'language_id' => $lang->id]);
            $new = [
                'title' => $rest[$p.'title'], 'hook' => $rest[$p.'hook'] ?? null, 'body' => $rest[$p.'body'],
                'takeaway' => $rest[$p.'takeaway'] ?? null, 'call_to_action' => $rest[$p.'call_to_action'] ?? null,
                'hashtags' => array_values(array_map(fn ($h) => ltrim($h, '#'), $rest[$p.'hashtags'] ?? [])),
            ];
            $textChanged = $t->exists && collect($new)->some(fn ($v, $k) => $t->{$k} != $v);
            if ($textChanged) {
                $t->snapshot('edited in admin');
                $t->revision++;
            }
            $status = ContentStatus::tryFrom($rest[$p.'status'] ?? '') ?? ContentStatus::PendingReview;
            $t->fill($new + ['code' => $item->code.'-'.$suffix, 'status' => $status]);
            if ($status === ContentStatus::Approved && ! $t->approved_at) {
                $t->approved_at = now();
                $t->approved_by = auth()->id();
            }
            $t->save();
            if ($textChanged) {
                AuditLog::record('content.translation_edited', $t);
            }
        }

        if (filled($rest['img_prompt'] ?? null)) {
            $prompt = $item->imagePrompt()->firstOrNew();
            if ($prompt->exists && $prompt->prompt !== $rest['img_prompt']) {
                $prompt->versions()->create(['revision' => $prompt->revision, 'data' => $prompt->only(['prompt', 'negative_prompt']), 'reason' => 'edited in admin', 'user_id' => auth()->id()]);
                $prompt->revision++;
            }
            $prompt->fill([
                'prompt' => $rest['img_prompt'], 'negative_prompt' => $rest['img_negative'] ?? null, 'visual_style' => $rest['img_style'] ?? null,
                'aspect_ratio' => $rest['img_ratio'] ?? '1:1', 'resolution' => $rest['img_resolution'] ?? '1080x1080', 'alt_text' => $rest['img_alt'] ?? null,
            ])->save();
        }
    }
}
