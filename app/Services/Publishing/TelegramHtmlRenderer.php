<?php

namespace App\Services\Publishing;

use App\Models\ContentTranslation;

/**
 * Turns a structured localized post into Telegram HTML.
 *
 * Content is never trusted as HTML: every field is escaped first, then a tiny, fixed markup is applied:
 *   **bold**           → <b>bold</b>
 *   lines "• …" / "1. …" keep their bullet or number
 *   lines "> …"        → <blockquote>…</blockquote>
 * Only b, i and blockquote tags are ever produced.
 */
class TelegramHtmlRenderer
{
    private const FORMAT_TEMPLATES = [
        'short_fact' => ['insight', 'classic', 'key'],
        'warning' => ['warning', 'shield'],
        'self_protection' => ['shield', 'strength'],
        'myth_fact' => ['myth'],
        'question_answer' => ['question'],
        'quiz' => ['quiz'],
        'poll' => ['quiz'],
        'reflection' => ['reflection', 'mirror'],
        'scenario' => ['story', 'case', 'eye'],
        'case_study' => ['case'],
        'educational_story' => ['story'],
        'hypothetical' => ['story', 'eye'],
        'observation_list' => ['list', 'eye'],
        'research_summary' => ['research'],
        'communication_technique' => ['talk', 'scale'],
        'practical_lesson' => ['strength', 'key'],
    ];

    public function templateFor(string $format, string $code): string
    {
        $options = self::FORMAT_TEMPLATES[$format] ?? ['classic', 'insight', 'mirror', 'heart', 'chess', 'scale'];

        return $options[crc32($code) % count($options)];
    }

    public function render(ContentTranslation $t, ?string $signature = null, ?string $template = null): string
    {
        $item = $t->contentItem;
        $template ??= $this->templateFor($item?->format ?? 'educational_lesson', $t->code);

        return $this->renderParts([
            'title' => $t->title,
            'hook' => $t->hook,
            'body' => $t->body,
            'takeaway' => $t->takeaway,
            'call_to_action' => $t->call_to_action,
            'hashtags' => $t->hashtags ?? [],
            'references' => $item?->references ?? [],
        ], $signature, $template);
    }

    /** @param array{title:string,hook:?string,body:string,takeaway:?string,call_to_action:?string,hashtags:array,references:array} $p */
    public function renderParts(array $p, ?string $signature, string $template): string
    {
        $tpl = config("post_templates.$template") ?? config('post_templates.classic');
        $blocks = [];

        $title = $this->inline($p['title']);
        $blocks[] = $tpl['emoji'].' '.($tpl['title'] === 'bold_italic' ? "<b><i>$title</i></b>" : "<b>$title</b>");

        if (filled($p['hook'] ?? null)) {
            $blocks[] = $this->inline($p['hook']);
        }
        $blocks[] = $this->body($p['body']);

        if (filled($p['takeaway'] ?? null)) {
            if ($tpl['divider'] !== '') {
                $blocks[] = $tpl['divider'];
            }
            $take = $this->inline($p['takeaway']);
            $blocks[] = match ($tpl['takeaway']) {
                'quote' => "<blockquote>$take</blockquote>",
                'italic' => "<i>$take</i>",
                'pin' => "📌 $take",
                default => $take,
            };
        }
        if (filled($p['call_to_action'] ?? null)) {
            $blocks[] = $this->inline($p['call_to_action']);
        }

        $footer = [];
        if (filled($signature)) {
            $footer[] = '— '.$this->escape($signature);
        }
        $tags = $this->hashtags($p['hashtags'] ?? []);
        if ($tags !== '') {
            $footer[] = $tags;
        }
        $books = $this->hashtags(array_map(fn ($r) => is_array($r) ? ($r['tag'] ?? $r['title'] ?? '') : (string) $r, $p['references'] ?? []));
        if ($books !== '') {
            $footer[] = '📚 '.$books;
        }
        if ($footer) {
            $blocks[] = implode("\n", $footer);
        }

        return implode("\n\n", array_filter($blocks, fn ($b) => trim($b) !== ''));
    }

    /** Length Telegram counts: text without HTML tags, in UTF-16 code units. */
    public function visibleLength(string $html): int
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    private function body(string $body): string
    {
        $out = [];
        foreach (preg_split('/\R/u', trim($body)) as $line) {
            $line = trim($line);
            if (str_starts_with($line, '>')) {
                $out[] = '<blockquote>'.$this->inline(ltrim(substr($line, 1))).'</blockquote>';
            } else {
                $out[] = $this->inline($line);
            }
        }

        return preg_replace("/\n{3,}/", "\n\n", implode("\n", $out));
    }

    private function inline(?string $text): string
    {
        $text = $this->escape(trim((string) $text));

        return preg_replace('/\*\*(.+?)\*\*/us', '<b>$1</b>', $text);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }

    private function hashtags(array $tags): string
    {
        $clean = [];
        foreach ($tags as $tag) {
            $tag = preg_replace('/[^\p{L}\p{N}_]+/u', '_', ltrim(trim((string) $tag), '#'));
            $tag = trim($tag, '_');
            if ($tag !== '') {
                $clean[] = '#'.$tag;
            }
        }

        return implode(' ', array_unique($clean));
    }
}
