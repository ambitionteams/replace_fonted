<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

/** Owner 2026-12-18 security pass: every web page and the MCP endpoint carry the browser hardening headers. */
class SecurityHeadersBaselineTest extends TestCase
{
    public function test_pages_and_mcp_send_hardening_headers(): void
    {
        foreach (['/', '/login', '/mcp', '/no-such-page', '/dashboard'] as $url) {
            $response = $this->get($url);
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy'), $url);
            $this->assertStringContainsString("object-src 'none'", (string) $response->headers->get('Content-Security-Policy'), $url);
        }
    }
}
