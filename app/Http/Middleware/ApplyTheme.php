<?php

namespace App\Http\Middleware;

use App\Services\Brand\ThemeManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Per-request theme choice, on top of the active theme registered at boot:
 *  - /admin always renders with the default theme, so a broken theme can never lock staff out.
 *  - Staff can preview any installed theme with ?preview_theme={slug} (kept in the session while they browse,
 *    ?preview_theme=off ends it). Visitors and clients cannot: the parameter is ignored for them.
 * A previewed page is marked noindex/private and gets a small "Previewing" bar with Activate and Exit.
 */
class ApplyTheme
{
    public const SESSION_KEY = 'preview_theme';

    public function __construct(private readonly ThemeManager $themes) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Start every request from the active theme (long-running workers reuse the singleton).
        $this->themes->reset();

        if ($request->is(config('admin.path'), config('admin.path').'/*')) {
            $this->themes->preview(ThemeManager::DEFAULT);

            return $next($request);
        }

        $staff = $request->user()?->isStaff() ?? false;
        if ($request->has('preview_theme') && $staff) {
            $wanted = (string) $request->query('preview_theme');
            in_array($wanted, ['', 'off'], true) || ! $this->themes->exists($wanted)
                ? $request->session()->forget(self::SESSION_KEY)
                : $request->session()->put(self::SESSION_KEY, $wanted);
        }

        $slug = $staff ? $request->session()->get(self::SESSION_KEY) : null;
        if (! $slug || ! $this->themes->preview($slug)) {
            return $next($request);
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $this->withBar($response, $slug);
    }

    private function withBar(Response $response, string $slug): Response
    {
        $html = $response->getContent();
        if (! is_string($html) || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || ! preg_match('/<body\b[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            return $response;
        }

        $theme = $this->themes->find($slug);
        $bar = view('admin.partials.theme-preview-bar', [
            'theme' => $theme,
            'active' => $this->themes->active() === $slug,
        ])->render();
        $at = $m[0][1] + strlen($m[0][0]);
        $response->setContent(substr($html, 0, $at).$bar.substr($html, $at));

        return $response;
    }
}
