<?php

namespace Tests\Unit;

use App\Support\AnnouncementHtml;
use Tests\TestCase;

class AnnouncementHtmlTest extends TestCase
{
    public function test_formatting_is_rebuilt_from_an_allowlist(): void
    {
        $result = AnnouncementHtml::sanitize('<p class="notice"><b>Ahoj</b><br><em>světe</em> &amp; text</p><ul><li>První</li></ul><a href="/tickets" target="_blank" title="Přehled">Odkaz</a>');
        $this->assertSame('<p><b>Ahoj</b><br><em>světe</em> &amp; text</p><ul><li>První</li></ul><a href="/tickets" title="Přehled" target="_blank" rel="noopener noreferrer">Odkaz</a>', $result);
        $this->assertSame($result, AnnouncementHtml::sanitize($result));
    }

    public function test_unapproved_elements_and_attributes_do_not_reach_the_output(): void
    {
        $result = AnnouncementHtml::sanitize('<section><p id="removed">Text</p><template>Hidden content</template><svg><title>Non-HTML</title></svg><a href="ftp://example.org/file" class="ignored">Link</a></section>');

        $this->assertSame('<p>Text</p><a>Link</a>', $result);
    }
}
