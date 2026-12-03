<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Services\Content\ContentImporter;
use Illuminate\Console\Command;

class ContentImport extends Command
{
    protected $signature = 'content:import
        {path? : A JSONL file or folder (default: content-library/validated)}
        {--brand= : Brand slug (default: the first brand)}
        {--force : Re-import files already imported and overwrite approved text (a version is kept)}
        {--dry-run : Validate only, write nothing}';

    protected $description = 'Import validated content-library batches into the database (idempotent)';

    public function handle(ContentImporter $importer): int
    {
        $brand = $this->option('brand') ? Brand::where('slug', $this->option('brand'))->first() : Brand::orderBy('id')->first();
        if (! $brand) {
            $this->error('No brand found. Run php artisan db:seed first.');

            return self::FAILURE;
        }
        $path = $this->argument('path') ?? config('automation.content_library_path').'/validated';
        $files = is_dir($path) ? glob(rtrim($path, '/').'/*.jsonl') : [$path];
        sort($files);
        if (! $files || ! file_exists($files[0])) {
            $this->warn("No JSONL files in $path");

            return self::SUCCESS;
        }
        $totals = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($files as $file) {
            $run = $importer->importFile($file, $brand, (bool) $this->option('force'), (bool) $this->option('dry-run'));
            if ($run->wasSkipped ?? false) {
                $this->line('<fg=gray>'.basename($file).': already imported</>');

                continue;
            }
            $this->line(sprintf('%s: %d items, %d created, %d updated, %d unchanged (approved), %d failed',
                basename($file), $run->items_total, $run->items_created, $run->items_updated, $run->items_skipped, $run->items_failed));
            foreach (array_slice($run->report ?? [], 0, 10) as $r) {
                $this->warn('  '.json_encode($r, JSON_UNESCAPED_UNICODE));
            }
            foreach ($totals as $k => $_) {
                $totals[$k] += $run->{'items_'.$k};
            }
        }
        $this->info("Done: {$totals['created']} created, {$totals['updated']} updated, {$totals['skipped']} unchanged, {$totals['failed']} failed.");
        if (! $this->option('dry-run') && ! app()->runningUnitTests()) {
            $count = \App\Models\ContentItem::where('brand_id', $brand->id)->count();
            $checkpoint = config('automation.content_library_path').'/checkpoints/imported.json';
            if (is_writable(dirname($checkpoint))) {
                @file_put_contents($checkpoint, json_encode(['count' => $count, 'at' => now()->toIso8601String()], JSON_PRETTY_PRINT)."\n");
            }
        }

        return $totals['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
