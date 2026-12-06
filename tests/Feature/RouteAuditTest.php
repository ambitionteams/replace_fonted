<?php

namespace Tests\Feature;

use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ZERO BROKEN LINKS rule (CLAUDE.md): crawls every internal link reachable from
 * the public pages and fails if any returns 4xx/5xx. Extend $seeds as pages are added.
 */
class RouteAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_internal_link_resolves(): void
    {
        $this->seed(PricingSeeder::class);

        $base = rtrim(config('app.url'), '/');
        $queue = ['/'];
        $seen = [];

        while ($path = array_shift($queue)) {
            if (isset($seen[$path])) {
                continue;
            }
            $response = $this->get($path);
            $status = $response->getStatusCode();
            $seen[$path] = $status;
            $this->assertLessThan(400, $status, "Broken link: {$path} returned {$status}");

            if ($response->isRedirect() || ! str_contains((string) $response->headers->get('content-type'), 'html')) {
                continue;
            }

            preg_match_all('/<a\s[^>]*href="([^"]+)"/i', $response->getContent(), $m);
            foreach ($m[1] as $href) {
                $href = html_entity_decode($href);
                if (str_starts_with($href, $base)) {
                    $href = substr($href, strlen($base)) ?: '/';
                }
                if (! str_starts_with($href, '/') || str_starts_with($href, '//')) {
                    continue; // external, mailto:, tel:, #anchor
                }
                $href = strtok($href, '#');
                if ($href && ! isset($seen[$href]) && ! str_starts_with($href, '/currency/')) {
                    $queue[] = $href;
                }
            }
        }

        // Every public GET page must be reachable by links from the homepage (header/footer sitemap).
        $public = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods())
                && ! str_contains($r->uri(), '{')
                && ! in_array('auth', $r->gatherMiddleware())
                && ! in_array($r->getName(), ['domains.check', 'storage.local', 'storage.local.upload'], true)
                && ! str_starts_with($r->uri(), '_') && $r->uri() !== 'up')
            ->map(fn ($r) => '/'.ltrim($r->uri(), '/'))
            ->values();

        foreach ($public as $uri) {
            $this->assertArrayHasKey($uri, $seen, "Page {$uri} is not linked from the site navigation");
        }
        $this->assertGreaterThanOrEqual(18, count($seen));
    }
}
