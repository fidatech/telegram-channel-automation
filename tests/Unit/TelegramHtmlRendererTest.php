<?php

namespace Tests\Unit;

use App\Services\Publishing\TelegramHtmlRenderer;
use Tests\TestCase;

class TelegramHtmlRendererTest extends TestCase
{
    private function render(array $overrides = [], string $template = 'classic'): string
    {
        return (new TelegramHtmlRenderer)->renderParts(array_merge([
            'title' => 'سرلیک', 'hook' => null, 'body' => 'متن', 'takeaway' => 'پایله', 'call_to_action' => null,
            'hashtags' => [], 'references' => [],
        ], $overrides), 'ورځنۍ ارواپوهنه', $template);
    }

    public function test_html_in_content_is_escaped(): void
    {
        $html = $this->render(['body' => '<script>alert(1)</script> <a href="x">link</a>']);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_only_safe_markup_is_produced(): void
    {
        $html = $this->render(['body' => "**مهم** خبره\n> یوه وینا\n• لومړی"]);
        $this->assertStringContainsString('<b>مهم</b>', $html);
        $this->assertStringContainsString('<blockquote>یوه وینا</blockquote>', $html);
        preg_match_all('/<\/?([a-z]+)/', $html, $m);
        $this->assertEmpty(array_diff(array_unique($m[1]), ['b', 'i', 'blockquote']));
    }

    public function test_hashtags_and_book_tags_are_normalised(): void
    {
        $html = $this->render([
            'hashtags' => ['#ارواپوهنه', 'ځان ساتنه', 'ارواپوهنه'],
            'references' => [['title' => 'Influence', 'author' => 'Robert Cialdini', 'tag' => 'Influence']],
        ]);
        $this->assertStringContainsString('#ارواپوهنه #ځان_ساتنه', $html);
        $this->assertSame(1, substr_count($html, '#ارواپوهنه'));
        $this->assertStringContainsString('📚 #Influence', $html);
        $this->assertStringContainsString('— ورځنۍ ارواپوهنه', $html);
    }

    public function test_visible_length_ignores_tags_and_counts_utf16(): void
    {
        $r = new TelegramHtmlRenderer;
        $this->assertSame(5, $r->visibleLength('<b>سلام</b>!'));
        $this->assertSame(2, $r->visibleLength('🧠'));
    }

    public function test_templates_rotate_deterministically(): void
    {
        $r = new TelegramHtmlRenderer;
        $this->assertSame($r->templateFor('scenario', 'DP-000001-PS'), $r->templateFor('scenario', 'DP-000001-PS'));
        $this->assertContains($r->templateFor('myth_fact', 'DP-000002-DA'), ['myth']);
        $this->assertCount(20, config('post_templates'));
    }
}
