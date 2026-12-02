<?php

namespace App\Support;

use Normalizer;

/**
 * Unicode-aware normalization for duplicate detection across English, Pashto and Dari.
 * Folds Arabic-script letter variants (ي/ی, ك/ک, ة/ه), strips diacritics, tatweel, ZWNJ,
 * punctuation and emoji, then collapses whitespace.
 */
class TextNormalizer
{
    private const FOLD = [
        'ي' => 'ی', 'ى' => 'ی', 'ئ' => 'ی', 'ې' => 'ی', 'ۍ' => 'ی', 'ێ' => 'ی',
        'ك' => 'ک', 'ګ' => 'گ', 'ة' => 'ه', 'ۀ' => 'ه', 'ؤ' => 'و',
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function normalize(?string $text): string
    {
        $text = (string) $text;
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_KC) ?: $text;
        }
        $text = mb_strtolower($text);
        $text = strtr($text, self::FOLD);
        // Arabic diacritics, tatweel, zero-width chars
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}\x{200B}-\x{200F}\x{FEFF}]/u', '', $text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    public static function wordCount(?string $text): int
    {
        $n = self::normalize($text);

        return $n === '' ? 0 : count(explode(' ', $n));
    }

    /** Word set used for keyword-overlap similarity. Stop words of 1–2 letters are dropped. */
    public static function tokens(?string $text): array
    {
        $words = array_filter(explode(' ', self::normalize($text)), fn ($w) => mb_strlen($w) > 2);

        return array_values(array_unique($words));
    }

    public static function jaccard(array $a, array $b): float
    {
        if (! $a || ! $b) {
            return 0.0;
        }
        $inter = count(array_intersect($a, $b));

        return $inter / count(array_unique(array_merge($a, $b)));
    }
}
