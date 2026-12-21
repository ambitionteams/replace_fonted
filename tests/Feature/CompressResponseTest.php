<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Pages go out gzipped when the browser accepts it (owner 2026-12-21: the server sent them uncompressed). */
class CompressResponseTest extends TestCase
{
    public function test_html_is_gzipped_only_when_accepted(): void
    {
        $plain = $this->get(route('about'));
        $plain->assertOk();
        $this->assertNull($plain->headers->get('Content-Encoding'));

        $gz = $this->get(route('about'), ['Accept-Encoding' => 'gzip, deflate, br']);
        $gz->assertOk();
        $this->assertSame('gzip', $gz->headers->get('Content-Encoding'));
        $this->assertContains('Accept-Encoding', $gz->baseResponse->getVary());
        $html = gzdecode($gz->getContent());
        $this->assertStringContainsString("</html>", $html);
        $this->assertEqualsWithDelta(strlen($plain->getContent()), strlen($html), 200); // same page (SVG ids differ per render)
        $this->assertLessThan(strlen($plain->getContent()) / 2, strlen($gz->getContent()));
    }

    public function test_redirects_and_small_bodies_are_left_alone(): void
    {
        $res = $this->get('/robots.txt', ['Accept-Encoding' => 'gzip']);
        $res->assertOk();
        $this->assertLessThan(1024, strlen($res->getContent()));
        $this->assertNull($res->headers->get('Content-Encoding'));
        $this->get(route('dashboard'), ['Accept-Encoding' => 'gzip'])->assertRedirect();
    }
}
