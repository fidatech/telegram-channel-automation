<?php

namespace App\Services\Media;

use App\Models\ContentItem;
use App\Models\MediaAsset;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Imports externally generated images (single files or ZIP archives, up to 100 images per import).
 * Files are matched to posts by the canonical id in their name (DP-000123-BASE.png, dp-000123.jpg …).
 *
 * ZIP safety: entries with absolute paths or "..", symlinks, too many entries, oversize files, a large total
 * uncompressed size or a suspicious compression ratio are refused; only image extensions are extracted, under
 * generated names, into a private temporary folder. Every image is then MIME-sniffed and size-checked by MediaStore.
 */
class ImageImporter
{
    public const MAX_IMAGES = 100;

    public const MAX_TOTAL_BYTES = 400 * 1024 * 1024;

    private const IMAGE_EXT = ['png', 'jpg', 'jpeg', 'webp'];

    public function __construct(private MediaStore $store) {}

    public static function baseDir(): string
    {
        return storage_path('app/private/image-imports');
    }

    /** True only for files this importer extracted itself (inside its private temp folder). */
    public static function ownsPath(?string $path): bool
    {
        $real = $path ? realpath($path) : false;
        $base = realpath(self::baseDir());

        return $real && $base && str_starts_with($real, $base.DIRECTORY_SEPARATOR) && is_file($real);
    }

    /**
     * @param  list<array{path:string, name:string}>  $files uploaded files (images or ZIPs)
     * @return list<array{key:string, name:string, path:string, code:?string, status:string, message:?string}>
     */
    public function analyze(array $files, string $prefix = 'DP'): array
    {
        $workDir = self::baseDir().'/'.Str::uuid();
        mkdir($workDir, 0700, true);
        $entries = [];
        foreach ($files as $f) {
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if ($ext === 'zip') {
                foreach ($this->extractZip($f['path'], $workDir) as $e) {
                    $entries[] = $e;
                }
            } elseif (in_array($ext, self::IMAGE_EXT, true)) {
                $dest = $workDir.'/'.Str::random(16).'.'.$ext;
                copy($f['path'], $dest);
                $entries[] = ['name' => $f['name'], 'path' => $dest];
            } else {
                $entries[] = ['name' => $f['name'], 'path' => '', 'status' => 'invalid', 'message' => 'Not an image or ZIP'];
            }
            if (count($entries) > self::MAX_IMAGES) {
                throw new RuntimeException('Import at most '.self::MAX_IMAGES.' images at a time.');
            }
        }

        $seen = [];
        $hashes = [];
        $out = [];
        foreach ($entries as $i => $e) {
            $row = ['key' => (string) $i, 'name' => $e['name'], 'path' => $e['path'], 'code' => null, 'status' => $e['status'] ?? 'matched', 'message' => $e['message'] ?? null];
            if ($row['status'] === 'invalid') {
                $out[] = $row;

                continue;
            }
            if (preg_match('/('.preg_quote($prefix, '/').')[-_ ]?(\d{1,6})/i', $e['name'], $m)) {
                $row['code'] = strtoupper($m[1]).'-'.str_pad($m[2], 6, '0', STR_PAD_LEFT);
            }
            $hash = hash_file('sha256', $e['path']);
            if (isset($hashes[$hash])) {
                $row['status'] = 'duplicate';
                $row['message'] = 'Same file as '.$hashes[$hash];
            } elseif (! $row['code'] || ! ContentItem::where('code', $row['code'])->exists()) {
                $row['status'] = 'unmatched';
                $row['message'] = $row['code'] ? "No post {$row['code']}" : 'No post id in the file name';
                $row['code'] = null;
            } elseif (isset($seen[$row['code']])) {
                $row['status'] = 'duplicate';
                $row['message'] = "Another file is already matched to {$row['code']}";
            } else {
                $this->flagExisting($row);
            }
            $hashes[$hash] ??= $e['name'];
            if ($row['code'] && $row['status'] !== 'duplicate') {
                $seen[$row['code']] = true;
            }
            $out[] = $row;
        }

        return $out;
    }

    public function flagExisting(array &$row): void
    {
        $item = ContentItem::where('code', $row['code'])->first();
        $approved = MediaAsset::where('content_item_id', $item->id)->where('variant', 'BASE')->where('status', 'approved')->exists();
        $row['status'] = $approved ? 'replaces_approved' : 'matched';
        $row['message'] = $approved ? 'This post already has an approved image' : null;
    }

    /** @return array{imported:int, skipped:int, failed:int, errors:list<string>} */
    public function commit(array $rows, bool $replaceApproved, bool $approve): array
    {
        $r = ['imported' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];
        $seen = [];
        foreach ($rows as $row) {
            // Statuses come back from the browser: re-derive them on the server before acting.
            if (in_array($row['status'], ['matched', 'replaces_approved'], true) && $row['code'] && ContentItem::where('code', $row['code'])->exists()) {
                $this->flagExisting($row);
                if (isset($seen[$row['code']])) {
                    $row['status'] = 'duplicate';
                }
                $seen[$row['code']] = true;
            } elseif (in_array($row['status'], ['matched', 'replaces_approved'], true)) {
                $row['status'] = 'unmatched';
            }
            $ok = $row['status'] === 'matched' || ($row['status'] === 'replaces_approved' && $replaceApproved);
            if (! $ok || ! $row['code'] || ! self::ownsPath($row['path'] ?? null)) {
                $r['skipped']++;

                continue;
            }
            try {
                $item = ContentItem::where('code', $row['code'])->firstOrFail();
                $this->store->storeFile($item, $row['path'], 'BASE', 'import', $approve);
                $r['imported']++;
            } catch (Throwable $e) {
                $r['failed']++;
                $r['errors'][] = "{$row['name']}: {$e->getMessage()}";
            }
        }
        $this->cleanup($rows);

        return $r;
    }

    public function cleanup(array $rows): void
    {
        $dirs = [];
        foreach ($rows as $row) {
            if (self::ownsPath($row['path'] ?? null)) {
                $real = realpath($row['path']);
                @unlink($real);
                $dirs[dirname($real)] = true;
            }
        }
        foreach (array_keys($dirs) as $d) {
            @rmdir($d); // only removed when empty
        }
    }

    /** @return list<array{name:string, path:string, status?:string, message?:string}> */
    private function extractZip(string $zipPath, string $workDir): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('The ZIP file could not be opened.');
        }
        if ($zip->numFiles > self::MAX_IMAGES * 3) {
            throw new RuntimeException('The ZIP contains too many files.');
        }
        $total = 0;
        $out = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $name = $st['name'];
            if (str_ends_with($name, '/') || str_starts_with(basename($name), '.') || str_contains($name, '__MACOSX')) {
                continue;
            }
            $unsafe = str_contains($name, '..') || str_starts_with($name, '/') || preg_match('/^[a-z]:/i', $name) || str_contains($name, "\0");
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($unsafe) {
                $out[] = ['name' => $name, 'path' => '', 'status' => 'invalid', 'message' => 'Unsafe path in ZIP'];

                continue;
            }
            if (! in_array($ext, self::IMAGE_EXT, true)) {
                continue; // manifest.json, README, prompts — ignored
            }
            $zip->getExternalAttributesIndex($i, $opsys, $attr);
            if ($opsys === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                $out[] = ['name' => $name, 'path' => '', 'status' => 'invalid', 'message' => 'Symbolic link'];

                continue;
            }
            if ($st['size'] > MediaStore::MAX_BYTES) {
                $out[] = ['name' => $name, 'path' => '', 'status' => 'invalid', 'message' => 'Larger than 15 MB'];

                continue;
            }
            if ($st['comp_size'] > 0 && $st['size'] / $st['comp_size'] > 100) {
                throw new RuntimeException("Suspicious compression ratio in $name.");
            }
            $total += $st['size'];
            if ($total > self::MAX_TOTAL_BYTES) {
                throw new RuntimeException('The ZIP is too large when unpacked.');
            }
            $dest = $workDir.'/'.Str::random(16).'.'.$ext;
            $in = $zip->getStream($name);
            $outFile = fopen($dest, 'w');
            $written = stream_copy_to_stream($in, $outFile, MediaStore::MAX_BYTES + 1);
            fclose($in);
            fclose($outFile);
            if ($written > MediaStore::MAX_BYTES) {
                @unlink($dest);
                $out[] = ['name' => $name, 'path' => '', 'status' => 'invalid', 'message' => 'Larger than 15 MB'];

                continue;
            }
            $out[] = ['name' => basename($name), 'path' => $dest];
        }
        $zip->close();

        return $out;
    }
}
