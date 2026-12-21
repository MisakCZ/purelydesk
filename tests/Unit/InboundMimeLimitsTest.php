<?php

namespace Tests\Unit;

use App\Services\InboundEmailParser;
use App\Support\HelpdeskContentLimits;
use LengthException;
use Tests\TestCase;

class InboundMimeLimitsTest extends TestCase
{
    public function test_mime_depth_is_bounded(): void
    {
        $raw = "Content-Type: text/plain\n\nSynthetic message.\n";
        $parser = new InboundEmailParser;
        for ($i = 1; $i <= HelpdeskContentLimits::MIME_DEPTH; $i++) {
            $raw = $this->wrap($raw, 'fixture-'.$i);
        }

        $this->assertSame('Synthetic message.', $parser->parse($raw)->body);
        $this->expectException(LengthException::class);
        $parser->parse($this->wrap($raw, 'fixture-outer'));
    }

    public function test_mime_part_budget_counts_container_and_parts(): void
    {
        $parser = new InboundEmailParser;
        $block = "--fixture\nContent-Type: text/plain\n\nSynthetic message.\n";
        $headers = "Content-Type: multipart/mixed; boundary=fixture\n\n";
        $this->assertSame('Synthetic message.', $parser->parse($headers.str_repeat($block, HelpdeskContentLimits::MIME_PARTS - 1)."--fixture--\n")->body);
        $this->expectException(LengthException::class);
        $parser->parse($headers.str_repeat($block, HelpdeskContentLimits::MIME_PARTS)."--fixture--\n");
    }

    private function wrap(string $raw, string $boundary): string
    {
        return "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\n\n--{$boundary}\n{$raw}--{$boundary}--\n";
    }
}
