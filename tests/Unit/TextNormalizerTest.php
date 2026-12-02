<?php

namespace Tests\Unit;

use App\Support\TextNormalizer;
use PHPUnit\Framework\TestCase;

class TextNormalizerTest extends TestCase
{
    public function test_arabic_script_variants_fold_together(): void
    {
        $this->assertSame(TextNormalizer::normalize('روان‌شناسي كودك'), TextNormalizer::normalize('روانشناسی کودک'));
    }

    public function test_punctuation_and_diacritics_are_ignored(): void
    {
        $this->assertSame('سلام دنیا', TextNormalizer::normalize('  سَلام، دنیا!!  '));
    }

    public function test_keyword_similarity(): void
    {
        $a = TextNormalizer::tokens('How guilt is used to pressure someone');
        $b = TextNormalizer::tokens('How guilt is used to pressure people');
        $this->assertGreaterThan(0.6, TextNormalizer::jaccard($a, $b));
        $this->assertSame(0.0, TextNormalizer::jaccard($a, []));
    }
}
