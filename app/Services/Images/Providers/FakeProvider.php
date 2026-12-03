<?php

namespace App\Services\Images\Providers;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;
use App\Services\Images\ProviderException;

/** Offline provider for tests and demos: draws a plain branded square. Never used unless selected. */
class FakeProvider extends BaseProvider
{
    public static array $failures = [];

    public static int $calls = 0;

    public function defaultModel(): string
    {
        return 'fake-1';
    }

    public function generate(ImageRequest $r): ImageResult
    {
        self::$calls++;
        if ($kind = array_shift(self::$failures)) {
            throw new ProviderException("Fake $kind failure", $kind);
        }
        $im = imagecreatetruecolor($r->width, $r->height);
        imagefill($im, 0, 0, imagecolorallocate($im, 20, 20, 22));
        $seed = crc32($r->prompt);
        imagefilledellipse($im, intdiv($r->width, 2), intdiv($r->height, 2), intdiv($r->width, 2), intdiv($r->height, 2),
            imagecolorallocate($im, 150 + $seed % 80, 120 + $seed % 60, 70));
        ob_start();
        imagepng($im);

        return new ImageResult((string) ob_get_clean(), 'fake-'.self::$calls);
    }
}
