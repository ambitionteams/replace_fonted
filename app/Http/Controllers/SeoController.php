<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

class SeoController extends Controller
{
    /** Named routes that must never appear in the sitemap (private, transactional or utility URLs). */
    public const PRIVATE = ['login', 'admin.login', 'dashboard', 'cart.index', 'currency.switch', 'domains.check', 'sitemap', 'robots', 'storage.local', 'storage.local.upload', 'mcp.oauth.resource', 'mcp.oauth.metadata'];

    /** Every public, parameter-free GET page, built from the route table so new pages appear automatically. */
    public static function publicRoutes(): array
    {
        return collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('GET', $r->methods(), true)
                && $r->getName()
                && ! str_contains($r->uri(), '{')
                && ! str_starts_with($r->getName(), 'legacy.')
                && ! str_starts_with($r->getName(), 'generated::') // route:cache names the nameless ones (machine addresses)
                && ! in_array($r->getName(), self::PRIVATE, true)
                && ! array_intersect(['auth', 'guest'], $r->gatherMiddleware())
                && $r->uri() !== 'up')
            ->map(fn (Route $r) => $r->getName())
            ->values()
            ->all();
    }

    public function sitemap(): Response
    {
        $priority = fn (string $name) => match (true) {
            $name === 'home' => '1.0',
            str_starts_with($name, 'hosting.'), in_array($name, ['email', 'domains.index'], true) => '0.9',
            str_starts_with($name, 'domains.') => '0.8',
            str_starts_with($name, 'legal.') => '0.3',
            default => '0.6',
        };

        $urls = array_map(fn ($name) => ['loc' => route($name), 'priority' => $priority($name)], self::publicRoutes());
        // Help articles (/docs/{slug}) have a parameter, so the route list above leaves them out.
        foreach (array_keys(config('docs.articles', [])) as $slug) {
            $urls[] = ['loc' => route('docs.show', $slug), 'priority' => '0.5'];
        }

        // The XML declaration is added here, not in the view: with short_open_tag=On (common on shared
        // hosting) Blade would treat "<?xml" as a PHP block.
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".view('seo.sitemap', ['urls' => $urls])->render();

        return response($xml)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $lines = ['User-agent: *'];
        if (app()->environment('production')) {
            foreach ([...(config('admin.path') === 'admin' ? ['/admin'] : []), '/cart', '/checkout', '/dashboard', '/login', '/register', '/currency/', '/domains/check'] as $path) {
                $lines[] = "Disallow: {$path}";
            }
        } else {
            $lines[] = 'Disallow: /'; // keep staging/local out of search engines
        }
        $lines[] = '';
        $lines[] = 'Sitemap: '.route('sitemap');

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
