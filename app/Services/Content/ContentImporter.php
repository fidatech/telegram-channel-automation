<?php

namespace App\Services\Content;

use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ContentImport;
use App\Models\ContentItem;
use App\Models\ContentTranslation;
use App\Models\Language;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Imports validated JSONL batches (content-library/validated/*.jsonl) idempotently.
 *
 * - New canonical ids are created with their translations and image prompt.
 * - Existing items are updated only if they are not approved (approved text is never overwritten
 *   unless $force is true, and even then a version snapshot is kept).
 * - A file whose checksum was already imported is skipped.
 */
class ContentImporter
{
    private const LANG_KEYS = ['pashto' => 'PS', 'dari' => 'DA', 'english' => 'EN'];

    /** @var array<string, Language> */
    private array $languages = [];

    public function __construct(private ContentValidator $validator) {}

    public function importFile(string $path, Brand $brand, bool $force = false, bool $dryRun = false): ContentImport
    {
        $checksum = hash_file('sha256', $path);
        $relative = Str::after($path, base_path().DIRECTORY_SEPARATOR);
        $existing = ContentImport::where('file', $relative)->where('checksum', $checksum)->where('status', 'completed')->first();
        if ($existing && ! $force) {
            $existing->wasSkipped = true;

            return $existing;
        }

        $this->languages = Language::all()->keyBy('suffix')->all();
        $import = $dryRun ? new ContentImport : ContentImport::updateOrCreate(
            ['file' => $relative, 'checksum' => $checksum],
            ['status' => 'running', 'user_id' => auth()->id()]
        );
        $stats = ['items_total' => 0, 'items_created' => 0, 'items_updated' => 0, 'items_skipped' => 0, 'items_failed' => 0];
        $report = [];

        $handle = fopen($path, 'r');
        $line = 0;
        while (($raw = fgets($handle)) !== false) {
            $line++;
            if (trim($raw) === '') {
                continue;
            }
            $stats['items_total']++;
            $data = json_decode($raw, true);
            if (! is_array($data)) {
                $stats['items_failed']++;
                $report[] = ['line' => $line, 'error' => 'Invalid JSON: '.json_last_error_msg()];

                continue;
            }
            $errors = $this->validator->validate($data, $brand);
            if ($errors) {
                $stats['items_failed']++;
                $report[] = ['line' => $line, 'content_id' => $data['content_id'] ?? null, 'errors' => $errors];

                continue;
            }
            try {
                $result = $dryRun ? 'created' : DB::transaction(fn () => $this->upsert($data, $brand, $force, basename($path, '.jsonl')));
                $stats['items_'.$result]++;
            } catch (Throwable $e) {
                $stats['items_failed']++;
                $report[] = ['line' => $line, 'content_id' => $data['content_id'] ?? null, 'error' => $e->getMessage()];
            }
        }
        fclose($handle);

        $import->fill($stats + ['status' => $stats['items_failed'] ? 'completed_with_errors' : 'completed', 'report' => $report ?: null]);
        if (! $dryRun) {
            $import->save();
        }

        return $import;
    }

    /** @return 'created'|'updated'|'skipped' */
    private function upsert(array $d, Brand $brand, bool $force, string $batch): string
    {
        $category = Category::where('brand_id', $brand->id)->where('slug', $d['category'])->firstOrFail();
        $sub = Category::firstOrCreate(
            ['brand_id' => $brand->id, 'slug' => $category->slug.'--'.Str::slug($d['subcategory'])],
            ['parent_id' => $category->id, 'name' => $d['subcategory']]
        );

        $item = ContentItem::withTrashed()->where('code', $d['content_id'])->first();
        $created = ! $item;
        if ($item && $item->status === ContentStatus::Approved && ! $force) {
            return 'skipped';
        }
        $item ??= new ContentItem(['code' => $d['content_id'], 'brand_id' => $brand->id, 'status' => ContentStatus::PendingReview]);
        if (! $created) {
            $item->versions()->create(['revision' => $item->revision, 'data' => $item->only(['topic', 'format', 'tags', 'references']), 'reason' => 'import']);
            $item->revision++;
        }

        $pub = $d['publishing'] ?? [];
        $item->fill([
            'category_id' => $category->id,
            'subcategory_id' => $sub->id,
            'topic' => $d['canonical_topic'],
            'format' => $d['format'],
            'length' => $d['length'] ?? 'short',
            'tags' => $d['tags'] ?? [],
            'editorial_objective' => $d['editorial_objective'] ?? null,
            'internal_summary' => $d['internal_summary'] ?? null,
            'evidence_class' => $d['evidence_classification'],
            'references' => $d['references'] ?? [],
            'is_fictional' => (bool) ($d['is_fictional'] ?? false),
            'video' => $d['video'] ?? null,
            'priority' => match ($pub['priority'] ?? 'normal') { 'high' => 8, 'low' => 3, default => 5 },
            'evergreen' => (bool) ($pub['evergreen'] ?? true),
            'time_slot' => $pub['recommended_time_slot'] ?? null,
            'source_batch' => $batch,
        ]);
        $item->save();

        foreach (self::LANG_KEYS as $key => $suffix) {
            if (empty($d[$key]) || ! isset($this->languages[$suffix])) {
                continue;
            }
            $loc = $d[$key];
            $t = ContentTranslation::firstOrNew(['content_item_id' => $item->id, 'language_id' => $this->languages[$suffix]->id]);
            if ($t->exists && $t->status === ContentStatus::Approved && ! $force) {
                continue;
            }
            if ($t->exists) {
                $t->snapshot('import');
                $t->revision++;
            }
            $t->fill([
                'code' => $d['content_id'].'-'.$suffix,
                'title' => $loc['title'],
                'hook' => $loc['hook'] ?? null,
                'body' => $loc['body'],
                'takeaway' => $loc['takeaway'] ?? null,
                'call_to_action' => ($loc['call_to_action'] ?? '') ?: null,
                'hashtags' => array_values(array_map(fn ($h) => ltrim($h, '#'), $loc['hashtags'] ?? [])),
                'status' => $t->exists && $t->status !== ContentStatus::Rejected ? $t->status : ContentStatus::PendingReview,
            ]);
            $t->save();
        }

        $m = $d['media'] ?? [];
        if (! empty($m['image_prompt'])) {
            $prompt = $item->imagePrompt()->firstOrNew();
            if ($prompt->exists && $prompt->prompt !== $m['image_prompt']) {
                $prompt->versions()->create(['revision' => $prompt->revision, 'data' => $prompt->only(['prompt', 'negative_prompt']), 'reason' => 'import']);
                $prompt->revision++;
            }
            $prompt->fill([
                'prompt' => $m['image_prompt'],
                'negative_prompt' => $m['negative_prompt'] ?? null,
                'alt_text' => $m['alternative_text'] ?? null,
                'visual_style' => $m['visual_style'] ?? null,
                'aspect_ratio' => $m['aspect_ratio'] ?? '1:1',
                'resolution' => $m['recommended_resolution'] ?? '1080x1080',
            ])->save();
        }

        return $created ? 'created' : 'updated';
    }
}
