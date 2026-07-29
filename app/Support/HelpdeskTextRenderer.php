<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

final class HelpdeskTextRenderer
{
    private const MAX_NESTING_DEPTH = 10;

    public function render(?string $text): HtmlString
    {
        $escaped = htmlspecialchars(
            $text ?? '',
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );

        [, $html] = $this->renderUntil($escaped);

        return new HtmlString(nl2br($html));
    }

    /**
     * @return array{bool, string, int}
     */
    private function renderUntil(
        string $text,
        int $offset = 0,
        ?string $closingToken = null,
        int $depth = 0,
    ): array
    {
        $html = '';
        $length = strlen($text);

        while ($offset < $length) {
            if ($closingToken !== null && str_starts_with(substr($text, $offset), $closingToken)) {
                return [true, $html, $offset + strlen($closingToken)];
            }

            if (str_starts_with(substr($text, $offset), '[url]')) {
                [$rendered, $newOffset] = $this->renderUrl($text, $offset);

                if ($newOffset !== null) {
                    $html .= $rendered;
                    $offset = $newOffset;

                    continue;
                }
            }

            [$renderedUrl, $newOffset] = $this->renderBareUrl($text, $offset);

            if ($newOffset !== null) {
                $html .= $renderedUrl;
                $offset = $newOffset;

                continue;
            }

            $format = $depth < self::MAX_NESTING_DEPTH
                ? $this->formatAt($text, $offset)
                : null;

            if ($format !== null) {
                [$openingToken, $closing, $htmlTag] = $format;
                [$closed, $inner, $newOffset] = $this->renderUntil(
                    $text,
                    $offset + strlen($openingToken),
                    $closing,
                    $depth + 1,
                );

                if ($closed) {
                    $html .= "<{$htmlTag}>{$inner}</{$htmlTag}>";
                    $offset = $newOffset;

                    continue;
                }

                $html .= $openingToken;
                $offset += strlen($openingToken);

                continue;
            }

            $html .= $text[$offset];
            $offset++;
        }

        return [$closingToken === null, $html, $offset];
    }

    /**
     * @return array{string, ?int}
     */
    private function renderUrl(string $text, int $offset): array
    {
        $contentStart = $offset + strlen('[url]');
        $closingOffset = strpos($text, '[/url]', $contentStart);

        if ($closingOffset === false) {
            return ['', null];
        }

        $escapedUrl = trim(substr($text, $contentStart, $closingOffset - $contentStart));
        $url = html_entity_decode($escapedUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $newOffset = $closingOffset + strlen('[/url]');

        if (! $this->isAllowedUrl($url)) {
            return ['[url]'.$escapedUrl.'[/url]', $newOffset];
        }

        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return [
            $this->link($safeUrl, $escapedUrl),
            $newOffset,
        ];
    }

    /**
     * @return array{string, ?int}
     */
    private function renderBareUrl(string $text, int $offset): array
    {
        if (! preg_match('/\Ahttps?:\/\/[^\s<>\[\]]+/iu', substr($text, $offset), $match)) {
            return ['', null];
        }

        $escapedCandidate = $match[0];
        $candidate = html_entity_decode($escapedCandidate, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        [$url, $punctuation] = $this->splitTrailingPunctuation($candidate);

        if (! $this->isAllowedUrl($url)) {
            return ['', null];
        }

        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safePunctuation = htmlspecialchars($punctuation, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return [
            $this->link($safeUrl, $safeUrl).$safePunctuation,
            $offset + strlen($escapedCandidate),
        ];
    }

    /**
     * @return array{string, string}
     */
    private function splitTrailingPunctuation(string $candidate): array
    {
        $url = rtrim($candidate, '.,;:!?');
        $punctuation = substr($candidate, strlen($url));

        while (
            str_ends_with($url, ')')
            && substr_count($url, ')') > substr_count($url, '(')
        ) {
            $url = substr($url, 0, -1);
            $punctuation = ')'.$punctuation;
        }

        return [$url, $punctuation];
    }

    private function link(string $safeUrl, string $safeLabel): string
    {
        return '<a href="'.$safeUrl.'" target="_blank" rel="noopener noreferrer nofollow">'.$safeLabel.'</a>';
    }

    private function isAllowedUrl(string $url): bool
    {
        if (! preg_match('/\Ahttps?:\/\/[^\s<>"\']+\z/iu', $url)) {
            return false;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        return in_array(mb_strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    /**
     * @return array{string, string, string}|null
     */
    private function formatAt(string $text, int $offset): ?array
    {
        foreach ([
            ['**', '**', 'strong'],
            ['[i]', '[/i]', 'em'],
            ['[u]', '[/u]', 'u'],
        ] as $format) {
            if (str_starts_with(substr($text, $offset), $format[0])) {
                return $format;
            }
        }

        return null;
    }
}
