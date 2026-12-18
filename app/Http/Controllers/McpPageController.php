<?php

namespace App\Http\Controllers;

use App\Support\Mcp;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Public MCP pages (owner 2026-12-18): /mcp-server (what it is, what AI apps can and can never do, security, prompts,
 * FAQ) and one step-by-step guide per AI app (/mcp-server/{slug}, its own route mcp.guide.{slug} so it is in the
 * sitemap). Copy in config/mcp_guides.php with :brand / :endpoint / :slug placeholders filled here.
 */
class McpPageController extends Controller
{
    public function index(): View
    {
        return view('mcp-pages.index', ['page' => self::fill(config('mcp_guides.landing')), 'guides' => self::guides()]);
    }

    public function guide(string $slug): View
    {
        $guides = self::guides();
        abort_unless(isset($guides[$slug]), 404);

        return view('mcp-pages.guide', ['slug' => $slug, 'guide' => $guides[$slug], 'guides' => $guides]);
    }

    /** @return array<string, array<string, mixed>> */
    public static function guides(): array
    {
        return array_map(fn (array $g) => self::fill($g), config('mcp_guides.guides', []));
    }

    /** Replaces :brand, :endpoint and :slug in every string of a config block. */
    private static function fill(array $block): array
    {
        $brand = (string) config('ambition.brand');
        $map = [':endpoint' => Mcp::endpoint(), ':brand' => $brand, ':slug' => Str::slug($brand) ?: 'hosting'];
        array_walk_recursive($block, function (&$value) use ($map) {
            if (is_string($value)) {
                $value = strtr($value, $map);
            }
        });

        return $block;
    }
}
