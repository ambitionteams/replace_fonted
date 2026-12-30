<?php

namespace Tests\Feature;

use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner 2026-12-30: a small bar at the bottom with exactly two buttons. */
class CookieBarTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_have_the_cookie_bar_with_two_buttons(): void
    {
        $this->seed(PricingSeeder::class);
        foreach (['home', 'contact', 'legal.privacy', 'login'] as $route) {
            $html = $this->get(route($route))->assertOk()->assertSee('Accept all cookies')->assertSee('Reject all cookies')->getContent();
            $this->assertSame(2, substr_count($html, 'data-cookie-choice='), $route);
        }
    }
}
