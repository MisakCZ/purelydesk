<?php

namespace Tests\Unit;

use App\Support\HelpdeskTextRenderer;
use PHPUnit\Framework\TestCase;

class HelpdeskTextRendererTest extends TestCase
{
    private HelpdeskTextRenderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->renderer = new HelpdeskTextRenderer();
    }

    public function test_plain_text_is_preserved_and_html_is_escaped(): void
    {
        $this->assertSame('Plain text &amp; details', $this->render('Plain text & details'));
        $this->assertSame(
            'Existing '.$this->link('https://example.org').' link is active',
            $this->render('Existing https://example.org link is active'),
        );
        $this->assertSame(
            'Příliš žluťoučký kůň',
            $this->render('Příliš žluťoučký kůň'),
        );
        $this->assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            $this->render('<script>alert(1)</script>'),
        );
    }

    public function test_supported_emphasis_tags_are_rendered(): void
    {
        $this->assertSame('<strong>Bold</strong>', $this->render('**Bold**'));
        $this->assertSame('<em>Italic</em>', $this->render('[i]Italic[/i]'));
        $this->assertSame('<u>Underline</u>', $this->render('[u]Underline[/u]'));
    }

    public function test_http_and_https_urls_are_rendered_as_safe_links(): void
    {
        $this->assertSame(
            '<a href="https://example.org/docs" target="_blank" rel="noopener noreferrer nofollow">https://example.org/docs</a>',
            $this->render('[url]https://example.org/docs[/url]'),
        );
        $this->assertSame(
            '<a href="http://example.org" target="_blank" rel="noopener noreferrer nofollow">http://example.org</a>',
            $this->render('[url]http://example.org[/url]'),
        );
    }

    public function test_standalone_and_sentence_urls_are_automatically_linked(): void
    {
        $this->assertSame(
            $this->link('https://example.org/docs'),
            $this->render('https://example.org/docs'),
        );
        $this->assertSame(
            'Documentation is at '.$this->link('http://example.org/help').' for reference.',
            $this->render('Documentation is at http://example.org/help for reference.'),
        );
    }

    public function test_multiple_bare_urls_are_linked_independently(): void
    {
        $this->assertSame(
            'Use '.$this->link('https://example.org/one').' or '.$this->link('http://example.org/two').'.',
            $this->render('Use https://example.org/one or http://example.org/two.'),
        );
    }

    public function test_sentence_punctuation_stays_outside_bare_links(): void
    {
        $this->assertSame(
            $this->link('https://example.org/one').'. '
                .$this->link('https://example.org/two').', ('
                .$this->link('https://example.org/three').').',
            $this->render(
                'https://example.org/one. https://example.org/two, (https://example.org/three).',
            ),
        );
        $this->assertSame(
            $this->link('https://example.org/function_(test)').'.',
            $this->render('https://example.org/function_(test).'),
        );
    }

    public function test_explicit_and_bare_urls_can_be_combined_without_double_linking(): void
    {
        $rendered = $this->render(
            '[url]https://example.org/explicit[/url] and https://example.org/bare',
        );

        $this->assertSame(
            $this->link('https://example.org/explicit').' and '.$this->link('https://example.org/bare'),
            $rendered,
        );
        $this->assertSame(2, substr_count($rendered, '<a href='));
        $this->assertSame(
            1,
            substr_count($this->render('[url]https://example.org/explicit[/url]'), '<a href='),
        );
    }

    public function test_disallowed_or_malformed_urls_remain_inert_text(): void
    {
        $this->assertSame(
            '[url]javascript:alert(1)[/url]',
            $this->render('[url]javascript:alert(1)[/url]'),
        );
        $this->assertSame(
            '[url]data:text/html,alert(1)[/url]',
            $this->render('[url]data:text/html,alert(1)[/url]'),
        );
        $this->assertSame(
            '[url]https://example.org/&quot; onclick=&quot;alert(1)[/url]',
            $this->render('[url]https://example.org/" onclick="alert(1)[/url]'),
        );
        $this->assertSame(
            'javascript:alert(1) data:text/html,alert(1)',
            $this->render('javascript:alert(1) data:text/html,alert(1)'),
        );
    }

    public function test_formatting_never_unescapes_html_content(): void
    {
        $this->assertSame(
            '<strong>&lt;img src=x onerror=alert(1)&gt;</strong>',
            $this->render('**<img src=x onerror=alert(1)>**'),
        );
        $this->assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt; '.$this->link('https://example.org/safe'),
            $this->render('<script>alert(1)</script> https://example.org/safe'),
        );
    }

    public function test_line_breaks_and_multiple_tags_are_preserved(): void
    {
        $this->assertSame(
            "<strong>First</strong><br />\n<em>Second</em> and <u>third</u>",
            $this->render("**First**\n[i]Second[/i] and [u]third[/u]"),
        );
    }

    public function test_incomplete_and_overlapping_tags_do_not_create_unsafe_html(): void
    {
        $this->assertSame('[i]Incomplete', $this->render('[i]Incomplete'));

        $rendered = $this->render('**bold [i]overlap** end[/i] <script>alert(1)</script>');

        $this->assertStringNotContainsString('<script>', $rendered);
        $this->assertStringContainsString('&lt;script&gt;', $rendered);
        $this->assertSame(substr_count($rendered, '<strong>'), substr_count($rendered, '</strong>'));
        $this->assertSame(substr_count($rendered, '<em>'), substr_count($rendered, '</em>'));
    }

    public function test_properly_nested_supported_tags_are_rendered(): void
    {
        $this->assertSame(
            '<strong>Bold and <em>italic</em></strong>',
            $this->render('**Bold and [i]italic[/i]**'),
        );
    }

    private function render(string $text): string
    {
        return $this->renderer->render($text)->toHtml();
    }

    private function link(string $url): string
    {
        return '<a href="'.$url.'" target="_blank" rel="noopener noreferrer nofollow">'.$url.'</a>';
    }
}
