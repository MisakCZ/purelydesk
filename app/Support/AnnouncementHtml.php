<?php

namespace App\Support;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

final class AnnouncementHtml
{
    private const TAGS = ['a', 'br', 'p', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li'];

    private const OMIT = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript'];

    public static function sanitize(string $input): string
    {
        if (trim($input) === '') {
            return '';
        }

        // Bound legacy input as well as new form submissions. Never return raw HTML.
        $input = mb_scrub(mb_strcut($input, 0, 262144, 'UTF-8'), 'UTF-8');
        $doc = HTMLDocument::createFromString($input, LIBXML_NOERROR, 'UTF-8');
        $body = $doc->getElementsByTagName('body')->item(0);

        return $body instanceof Element ? self::children($body, 0) : '';
    }

    private static function children(Node $node, int $depth): string
    {
        if ($depth > 64) {
            return '';
        }

        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof Text) {
                $html .= e($child->data);

                continue;
            }

            if (! $child instanceof Element || $child->namespaceURI !== 'http://www.w3.org/1999/xhtml'
                || in_array($child->localName, self::OMIT, true)) {
                continue;
            }

            $tag = $child->localName;
            $contents = self::children($child, $depth + 1);
            if (! in_array($tag, self::TAGS, true)) {
                $html .= $contents;

                continue;
            }

            $html .= match ($tag) {
                'br' => '<br>',
                'a' => '<a'.self::linkAttributes($child).'>'.$contents.'</a>',
                default => '<'.$tag.'>'.$contents.'</'.$tag.'>',
            };
        }

        return $html;
    }

    private static function linkAttributes(Element $element): string
    {
        $href = trim($element->getAttribute('href') ?? '');
        $attributes = '';
        if (self::safeHref($href)) {
            $attributes .= ' href="'.e($href).'"';
        }

        if ($element->hasAttribute('title')) {
            $attributes .= ' title="'.e($element->getAttribute('title')).'"';
        }

        return $attributes.match ($element->getAttribute('target')) {
            '_blank' => ' target="_blank" rel="noopener noreferrer"',
            '_self' => ' target="_self"',
            default => '',
        };
    }

    private static function safeHref(string $href): bool
    {
        if ($href === '' || str_contains($href, '\\') || preg_match('/[\\p{C}]/u', $href)) {
            return false;
        }

        if (str_starts_with($href, '#') || (str_starts_with($href, '/') && ! str_starts_with($href, '//'))) {
            return true;
        }

        $scheme = strtolower((string) parse_url($href, PHP_URL_SCHEME));
        if (in_array($scheme, ['http', 'https'], true)) {
            return filled(parse_url($href, PHP_URL_HOST));
        }

        return in_array($scheme, ['mailto', 'tel'], true);
    }
}
