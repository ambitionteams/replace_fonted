<?php

namespace Tests\Feature;

use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Guards the bright "Daylight & Cobalt" theme (CLAUDE.md §6): no dark surfaces, no retired dark tokens,
 * no near-black fills in illustrations.
 */
class LightThemeTest extends TestCase
{
    use RefreshDatabase;

    /** Utilities and props of the retired dark palette. */
    private const RETIRED = '/\b(on-dark|onDark|bg-midnight|bg-navy|(?:border|divide|bg)-line-dark|text-mute|bg-mute|cobalt-bright|segmented-on-dark|btn-ghost-light)\b/';

    public function test_views_and_scripts_use_no_retired_dark_tokens(): void
    {
        $hits = [];
        foreach (Finder::create()->files()->in([resource_path('views'), resource_path('js'), resource_path('themes')]) as $file) {
            foreach (explode("\n", $file->getContents()) as $n => $line) {
                if (preg_match(self::RETIRED, $line, $m)) {
                    $hits[] = $file->getRelativePathname().':'.($n + 1).' '.$m[0];
                }
            }
        }

        $this->assertSame([], $hits, "Dark-theme tokens are retired; use the light tokens:\n".implode("\n", $hits));
    }

    public function test_theme_defines_no_dark_surface_tokens(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        foreach (['midnight', 'navy', 'line-dark', 'mute', 'cobalt-bright'] as $token) {
            $this->assertStringNotContainsString("--color-{$token}:", $css);
        }
        foreach (['cloud', 'cloud-deep', 'line-sky', 'indigo'] as $token) {
            $this->assertStringContainsString("--color-{$token}:", $css);
        }
    }

    public function test_illustrations_use_no_near_black_colours(): void
    {
        $dark = [];
        foreach (Finder::create()->files()->in([resource_path('views'), resource_path('themes')]) as $file) {
            preg_match_all('/#([0-9a-fA-F]{6})\b/', $file->getContents(), $m);
            foreach (array_unique($m[1]) as $hex) {
                if ($this->luminance($hex) < 0.08) {
                    $dark[] = $file->getRelativePathname().' #'.$hex;
                }
            }
        }

        $this->assertSame([], $dark, "Illustrations must stay light (use palette hex at or above cobalt's lightness):\n".implode("\n", $dark));
    }

    public function test_pages_render_light_hero_and_footer(): void
    {
        $this->seed(PricingSeeder::class);

        $this->get('/')->assertOk()
            ->assertSee('hero-light', false)
            ->assertSee('<meta name="theme-color" content="#ffffff">', false)
            ->assertSee('<footer class="mt-0 border-t border-line-sky bg-sky', false);
        $this->get('/hosting/vps')->assertOk()->assertSee('hero-light', false);
    }

    private function luminance(string $hex): float
    {
        $c = array_map(function (string $pair) {
            $v = hexdec($pair) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }
}
