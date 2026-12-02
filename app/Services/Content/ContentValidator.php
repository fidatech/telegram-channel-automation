<?php

namespace App\Services\Content;

use App\Enums\ContentFormat;
use App\Enums\EvidenceClass;
use App\Models\Brand;
use App\Models\Category;

/** Server-side validation of one content-library item before import (mirrors content-library/tools/cl.py). */
class ContentValidator
{
    private const PASHTO_ONLY = ['ټ', 'ډ', 'ړ', 'ښ', 'ږ', 'ځ', 'څ', 'ګ', 'ڼ', 'ې', 'ۍ'];

    private array $categorySlugs = [];

    /** @return list<string> */
    public function validate(array $d, Brand $brand): array
    {
        $e = [];
        foreach (['content_id', 'canonical_topic', 'category', 'subcategory', 'format', 'evidence_classification', 'pashto', 'dari'] as $k) {
            if (empty($d[$k])) {
                $e[] = "missing $k";
            }
        }
        if ($e) {
            return $e;
        }
        if (! preg_match('/^'.preg_quote($brand->code_prefix, '/').'-\d{6}$/', $d['content_id'])) {
            $e[] = "content_id must look like {$brand->code_prefix}-000001";
        }
        $this->categorySlugs[$brand->id] ??= Category::where('brand_id', $brand->id)->whereNull('parent_id')->pluck('slug')->flip()->all();
        if (! isset($this->categorySlugs[$brand->id][$d['category']])) {
            $e[] = "unknown category {$d['category']}";
        }
        if (! ContentFormat::tryFrom($d['format']) && $d['format'] !== 'poll') {
            $e[] = "unknown format {$d['format']}";
        }
        if (! EvidenceClass::tryFrom($d['evidence_classification'])) {
            $e[] = "unknown evidence_classification {$d['evidence_classification']}";
        }
        foreach (['pashto', 'dari'] as $key) {
            $loc = $d[$key];
            foreach (['title', 'body'] as $f) {
                if (blank($loc[$f] ?? null)) {
                    $e[] = "$key.$f is empty";
                }
            }
            $text = implode("\n", array_map('strval', array_filter([$loc['title'] ?? '', $loc['hook'] ?? '', $loc['body'] ?? '', $loc['takeaway'] ?? ''])));
            if (preg_match('/<\/?[a-z][^>]*>/i', $text)) {
                $e[] = "$key contains HTML";
            }
            $hasPashto = (bool) array_filter(self::PASHTO_ONLY, fn ($c) => str_contains($text, $c));
            if ($key === 'pashto' && ! $hasPashto) {
                $e[] = 'pashto has no Pashto-specific letters';
            }
            if ($key === 'dari' && $hasPashto) {
                $e[] = 'dari contains Pashto-only letters';
            }
            if (mb_strlen($loc['title'] ?? '') > 255) {
                $e[] = "$key.title is too long";
            }
        }
        foreach ($d['references'] ?? [] as $r) {
            if (! is_array($r) || blank($r['title'] ?? null) || ! preg_match('/^[A-Za-z0-9_]+$/', $r['tag'] ?? '')) {
                $e[] = 'invalid reference';
            }
        }

        return $e;
    }
}
