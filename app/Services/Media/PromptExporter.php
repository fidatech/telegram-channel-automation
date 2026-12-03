<?php

namespace App\Services\Media;

use App\Models\ContentItem;
use Illuminate\Support\Collection;
use RuntimeException;
use ZipArchive;

/** Exports image prompts for external generation. Filenames tell the importer which post an image belongs to. */
class PromptExporter
{
    public const FORMATS = ['json' => 'JSON', 'jsonl' => 'JSONL', 'csv' => 'CSV', 'txt' => 'TXT', 'zip' => 'ZIP (one .txt per prompt + manifest.json)'];

    /** @param Collection<int, ContentItem> $items  @return array{path: string, name: string} */
    public function export(Collection $items, string $format): array
    {
        $max = 100;
        if ($items->count() > $max) {
            throw new RuntimeException("Export at most $max posts at a time.");
        }
        $brandInstructions = $items->first()?->brand?->settings['image_instructions'] ?? null;
        $rows = $items->filter(fn ($i) => $i->imagePrompt)->map(fn (ContentItem $i) => [
            'content_id' => $i->code,
            'title' => $i->translation('PS')?->title ?? $i->topic,
            'topic' => $i->topic,
            'image_prompt' => $i->imagePrompt->prompt,
            'negative_prompt' => $i->imagePrompt->negative_prompt,
            'visual_style' => $i->imagePrompt->visual_style,
            'aspect_ratio' => $i->imagePrompt->aspect_ratio,
            'recommended_resolution' => $i->imagePrompt->resolution,
            'expected_filename' => $i->code.'-BASE.png',
            'brand_instructions' => $brandInstructions,
        ])->values();

        $stamp = now()->format('Ymd-His');
        $name = "image-prompts-$stamp.$format";
        $path = storage_path("app/private/exports/$name");
        @mkdir(dirname($path), 0775, true);

        match ($format) {
            'json' => file_put_contents($path, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'jsonl' => file_put_contents($path, $rows->map(fn ($r) => json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->implode("\n")."\n"),
            'csv' => $this->csv($path, $rows),
            'txt' => file_put_contents($path, $rows->map(fn ($r) => $this->txt($r))->implode("\n\n".str_repeat('=', 60)."\n\n")),
            'zip' => $this->zip($path, $rows),
            default => throw new RuntimeException("Unknown format $format"),
        };

        return ['path' => $path, 'name' => $name];
    }

    private function txt(array $r): string
    {
        return "{$r['content_id']} → save as {$r['expected_filename']}\n{$r['title']}\n\nPROMPT:\n{$r['image_prompt']}\n\nNEGATIVE:\n{$r['negative_prompt']}\n\nStyle: {$r['visual_style']} · Ratio: {$r['aspect_ratio']} · Size: {$r['recommended_resolution']}";
    }

    private function csv(string $path, Collection $rows): void
    {
        $f = fopen($path, 'w');
        fwrite($f, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Pashto correctly
        fputcsv($f, array_keys($rows->first() ?? ['content_id' => '']));
        foreach ($rows as $r) {
            fputcsv($f, $r);
        }
        fclose($f);
    }

    private function zip(string $path, Collection $rows): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the ZIP file.');
        }
        foreach ($rows as $r) {
            $zip->addFromString("prompts/{$r['content_id']}.txt", $this->txt($r));
        }
        $zip->addFromString('manifest.json', json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('README.txt', "Generate one image per prompt and save it with the expected filename (for example DP-000001-BASE.png).\nThen upload the images or a ZIP of them in Mind Studio → Scheduled posts → Import images.\n");
        $zip->close();
    }
}
