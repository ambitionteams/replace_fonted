<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Every JSON-LD block must be valid JSON with a schema.org context (Blade's @context directive once broke it). */
class JsonLdTest extends TestCase
{
    public function test_json_ld_blocks_are_valid_json(): void
    {
        foreach (['home', 'hosting.shared', 'hosting.agent'] as $route) {
            $html = $this->get(route($route))->assertOk()->getContent();
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
            $this->assertNotEmpty($m[1], "{$route} has no JSON-LD");
            foreach ($m[1] as $json) {
                $data = json_decode($json, true);
                $this->assertIsArray($data, "{$route}: invalid JSON-LD");
                $this->assertSame('https://schema.org', $data['@context'] ?? null);
            }
        }
    }
}
