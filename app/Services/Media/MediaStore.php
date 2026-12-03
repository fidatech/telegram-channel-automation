<?php

namespace App\Services\Media;

use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Stores an uploaded or imported image as a content item's media (BASE by default). Previous versions are kept. */
class MediaStore
{
    public const MIMES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public const MAX_BYTES = 15 * 1024 * 1024;

    public function storeFile(ContentItem $item, string $path, string $variant = 'BASE', string $source = 'upload', bool $approve = false): MediaAsset
    {
        if (! is_file($path) || filesize($path) === 0) {
            throw new RuntimeException('The file is empty or missing.');
        }
        if (filesize($path) > self::MAX_BYTES) {
            throw new RuntimeException('The image is larger than 15 MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! isset(self::MIMES[$mime])) {
            throw new RuntimeException("Only PNG, JPEG or WebP images are accepted (got $mime).");
        }
        $size = @getimagesize($path);
        if (! $size || $size[0] < 256 || $size[1] < 256 || $size[0] > 8000 || $size[1] > 8000) {
            throw new RuntimeException('The image must be between 256 and 8000 pixels on each side.');
        }
        $hash = hash_file('sha256', $path);
        $existing = MediaAsset::where('content_item_id', $item->id)->where('variant', $variant)->where('sha256', $hash)->first();
        if ($existing) {
            return $existing;
        }

        $variant = strtoupper($variant);
        $name = sprintf('media/%s/%s-%s-%s.%s', $item->code, $item->code, $variant, substr($hash, 0, 8), self::MIMES[$mime]);
        Storage::disk('public')->put($name, fopen($path, 'r'));

        $asset = MediaAsset::create([
            'brand_id' => $item->brand_id,
            'content_item_id' => $item->id,
            'variant' => $variant,
            'disk' => 'public',
            'path' => $name,
            'mime' => $mime,
            'width' => $size[0],
            'height' => $size[1],
            'size' => filesize($path),
            'sha256' => $hash,
            'source' => $source,
            'prompt_snapshot' => $item->imagePrompt?->prompt,
            'prompt_revision' => $item->imagePrompt?->revision,
            'status' => $approve ? 'approved' : 'pending_approval',
            'approved_by' => $approve ? auth()->id() : null,
            'approved_at' => $approve ? now() : null,
            'user_id' => auth()->id(),
        ]);
        AuditLog::record('media.added', $asset, ['item' => $item->code, 'source' => $source]);

        return $asset;
    }

    public function storeUpload(ContentItem $item, UploadedFile|string $file, bool $approve): MediaAsset
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : Storage::disk('local')->path($file);
        try {
            return $this->storeFile($item, $path, 'BASE', 'upload', $approve);
        } finally {
            if (is_string($file)) {
                Storage::disk('local')->delete($file);
            }
        }
    }
}
