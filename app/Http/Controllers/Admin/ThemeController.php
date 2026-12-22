<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ApplyTheme;
use App\Services\Brand\BrandService;
use App\Services\Brand\ThemeManager;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** /admin/themes: gallery of installed themes, preview, 1-click activation (admins only). Uploading a theme ZIP was removed (owner 2026-12-22: a theme is code that runs on the server). */
class ThemeController extends Controller
{
    public function __construct(private readonly ThemeManager $themes) {}

    public function index(): View
    {
        return view('admin.themes', [
            'themes' => $this->themes->all(),
            'active' => $this->themes->active(),
        ]);
    }

    public function screenshot(string $slug): BinaryFileResponse
    {
        $theme = $this->themes->find($slug);
        abort_unless($theme && $theme['screenshot'], 404);
        $ext = strtolower(pathinfo($theme['screenshot'], PATHINFO_EXTENSION));
        // SVG screenshots are only trusted from bundled themes (uploads cannot ship SVG).
        abort_if($ext === 'svg' && $theme['source'] !== 'bundled', 404);
        $type = ['svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'][$ext] ?? null;
        abort_unless($type, 404);

        return response()->file($theme['path'].'/'.$theme['screenshot'], [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function activate(Request $request, string $slug, BrandService $brand): RedirectResponse
    {
        $theme = $this->themes->find($slug);
        abort_unless($theme, 404);

        $previous = $this->themes->active();
        $brand->set(['theme' => $theme['slug']]);
        $request->session()->forget(ApplyTheme::SESSION_KEY);
        Audit::log('theme.activated', null, ['theme' => $theme['slug'], 'previous' => $previous, 'version' => $theme['version']]);

        return redirect()->route('admin.themes')->with('status', "{$theme['name']} is now the live theme for every visitor.");
    }
}
