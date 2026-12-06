<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ApplyTheme;
use App\Services\Brand\BrandService;
use App\Services\Brand\ThemeInstaller;
use App\Services\Brand\ThemeManager;
use App\Services\Brand\ThemeValidationException;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** /admin/themes: gallery of installed themes, preview, 1-click activation and ZIP install (admins only). */
class ThemeController extends Controller
{
    public function __construct(private readonly ThemeManager $themes, private readonly ThemeInstaller $installer) {}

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

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'theme' => ['required', 'file', 'mimes:zip', 'max:'.(ThemeInstaller::MAX_ZIP_BYTES / 1024)],
            'replace' => ['nullable', 'boolean'],
        ], ['theme.mimes' => 'Upload the theme as a .zip file.']);

        try {
            $slug = $this->installer->install($request->file('theme')->getRealPath(), $request->boolean('replace'));
        } catch (ThemeValidationException $e) {
            Audit::log('theme.rejected', null, ['file' => $request->file('theme')->getClientOriginalName(), 'errors' => array_slice($e->errors(), 0, 10)]);

            return back()->withErrors(['theme' => 'The theme was not installed.'])->with('theme_errors', $e->errors());
        }

        $theme = $this->themes->find($slug);
        Audit::log('theme.installed', null, ['theme' => $slug, 'version' => $theme['version'] ?? null, 'views' => $theme['overrides'] ?? 0]);

        return redirect()->route('admin.themes')->with('status', "Installed {$theme['name']}. Preview it before you activate it.");
    }

    public function destroy(string $slug): RedirectResponse
    {
        abort_if($this->themes->active() === $slug, 422, 'Activate another theme before deleting this one.');

        try {
            $this->installer->uninstall($slug);
        } catch (ThemeValidationException $e) {
            return back()->withErrors(['theme' => $e->errors()[0]]);
        }
        Audit::log('theme.deleted', null, ['theme' => $slug]);

        return redirect()->route('admin.themes')->with('status', 'Theme deleted.');
    }
}
