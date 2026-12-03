<?php

namespace App\Services\Images;

use RuntimeException;

/** Centre-crops to the wanted aspect ratio and resizes to the target size (e.g. 1024² → 1080²). JPEG output. */
class ImageProcessor
{
    public function fit(string $bytes, int $width, int $height, int $quality = 90): string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            throw new RuntimeException('The provider returned data that is not an image.');
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        $target = $width / $height;
        if ($sw / $sh > $target) {
            $cw = (int) round($sh * $target);
            $ch = $sh;
        } else {
            $cw = $sw;
            $ch = (int) round($sw / $target);
        }
        $x = intdiv($sw - $cw, 2);
        $y = intdiv($sh - $ch, 2);
        $dst = imagecreatetruecolor($width, $height);
        imagecopyresampled($dst, $src, 0, 0, $x, $y, $width, $height, $cw, $ch);
        ob_start();
        imagejpeg($dst, null, $quality);

        return (string) ob_get_clean();
    }

    /** "1080x1350" → [1080, 1350] */
    public static function size(string $size): array
    {
        if (preg_match('/^(\d{3,4})\s*[x×]\s*(\d{3,4})$/', trim($size), $m)) {
            return [min(4096, max(256, (int) $m[1])), min(4096, max(256, (int) $m[2]))];
        }

        return [1080, 1080];
    }

    /** Size requested from the provider: ~1 megapixel with the same aspect ratio, multiples of 64. */
    public static function generationSize(int $w, int $h): array
    {
        $scale = sqrt(1024 * 1024 / ($w * $h));

        return [max(512, (int) (round($w * $scale / 64) * 64)), max(512, (int) (round($h * $scale / 64) * 64))];
    }
}
