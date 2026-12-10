<?php

namespace App\Services\Brand;

use Illuminate\Support\Facades\View;

/**
 * Plug-and-play frontend themes, like WHMCS /templates.
 *
 * A theme is a folder {root}/{slug}/ with a theme.json manifest and an optional views/ directory holding only the
 * Blade views it changes. The active (or previewed) theme's views/ folder is put in front of the view finder, so
 * controllers, components, billing and provisioning keep returning the same view names: a theme never touches the
 * backend, and every theme reads the same data contracts (PricingService, BrandService, config('ambition.*')).
 *
 * Roots: resources/themes (bundled, shipped in git) and storage/app/themes (installed from a ZIP at /admin/themes).
 * "default" is the approved Daylight & Cobalt UI in resources/views; its folder holds only its manifest.
 *
 * theme.json: {"name", "version", "author", "description", "screenshot": "screenshot.svg",
 *              "layouts": ["app", "document", "client"], "assets": ["resources/themes/x/app.css"] (bundled, Vite)}
 * Installed themes cannot add Vite entries (no build step at runtime); CSS they ship in assets/*.css is copied to
 * public/themes/{slug}/ and linked after the core stylesheet.
 */
class ThemeManager
{
    public const DEFAULT = 'default';

    /** Older settings stored the default theme under this name. */
    private const ALIASES = ['daylight' => self::DEFAULT];

    public const CORE_ASSETS = ['resources/css/app.css', 'resources/js/app.js'];

    private ?string $previewing = null;

    private ?array $themes = null;

    /** @return array<string, string> root path => "bundled" | "installed" */
    public function roots(): array
    {
        return [resource_path('themes') => 'bundled', $this->installRoot() => 'installed'];
    }

    public function installRoot(): string
    {
        return rtrim((string) (config('admin.themes_path') ?: storage_path('app/themes')), '/\\');
    }

    /**
     * Every theme found, default first.
     *
     * @return array<string, array{slug: string, name: string, version: string, author: string, description: string,
     *                             layouts: array, source: string, path: string, screenshot: ?string, overrides: int, manifest: array}>
     */
    public function all(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }

        $themes = [self::DEFAULT => $this->describe(self::DEFAULT, resource_path('themes/'.self::DEFAULT), 'bundled')];
        foreach ($this->roots() as $root => $source) {
            foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $slug = basename($dir);
                if (! isset($themes[$slug]) && self::validSlug($slug)) {
                    $themes[$slug] = $this->describe($slug, $dir, $source);
                }
            }
        }

        return $this->themes = $themes;
    }

    /** @return array<string, string> slug => name (for selects and validation) */
    public function available(): array
    {
        return array_map(fn (array $t) => $t['name'], $this->all());
    }

    public function find(string $slug): ?array
    {
        return $this->all()[self::ALIASES[$slug] ?? $slug] ?? null;
    }

    public function exists(string $slug): bool
    {
        return $this->resolveThemeDir($slug) !== null;
    }

    /** The theme chosen at /admin/themes (the "theme" site setting), or the default when it is gone. */
    public function active(): string
    {
        $theme = (string) config('ambition.theme', self::DEFAULT);
        $theme = self::ALIASES[$theme] ?? $theme;

        return $this->exists($theme) ? $theme : self::DEFAULT;
    }

    /** The theme this request renders with: a staff preview wins over the active one. */
    public function current(): string
    {
        return $this->previewing ?? $this->active();
    }

    public function previewing(): ?string
    {
        return $this->previewing;
    }

    /** Puts the active theme's views in front of the defaults. Called once at boot. */
    public function boot(): void
    {
        $this->use($this->active());
    }

    /** Back to the active theme with no preview (start of each request). */
    public function reset(): void
    {
        $this->previewing = null;
        $this->use($this->active());
    }

    /** Renders the rest of this request with another installed theme (staff preview). */
    public function preview(string $slug): bool
    {
        $slug = self::ALIASES[$slug] ?? $slug;
        if (! $this->exists($slug)) {
            return false;
        }
        $this->previewing = $slug;
        $this->use($slug);

        return true;
    }

    /** Clears the cached theme list (after an install or delete). */
    public function refresh(): void
    {
        $this->themes = null;
    }

    /** Vite entry points for the layout. */
    public function assets(): array
    {
        $slug = $this->current();
        if ($slug === self::DEFAULT) {
            return self::CORE_ASSETS;
        }

        $resolved = $this->resolveThemeDir($slug);
        if ($resolved && $resolved['source'] === 'bundled') {
            $manifest = self::readManifest($resolved['path']);
            if (! empty($manifest['assets'])) {
                return array_values((array) $manifest['assets']);
            }
        }

        return self::CORE_ASSETS;
    }

    /** Plain stylesheets an installed theme ships (public/themes/{slug}/*.css), linked after the core CSS. */
    public function stylesheets(): array
    {
        $slug = $this->current();
        if ($slug === self::DEFAULT || ! is_dir($dir = public_path("themes/{$slug}"))) {
            return [];
        }

        $files = glob($dir.'/*.css') ?: [];

        return array_map(fn ($f) => asset("themes/{$slug}/".basename($f)).'?v='.filemtime($f), $files);
    }

    public static function validSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', $slug);
    }

    /** Swaps the theme views folder at the front of the finder (view lookups made so far are forgotten). */
    private function use(string $slug): void
    {
        $slug = self::ALIASES[$slug] ?? $slug;
        $finder = View::getFinder();
        $existing = $finder->getPaths();
        $paths = array_values(array_filter($existing, fn ($p) => ! $this->isThemePath($p)));
        $resolved = $slug !== self::DEFAULT ? $this->resolveThemeDir($slug) : null;
        if ($resolved && is_dir($views = $resolved['path'].'/views')) {
            array_unshift($paths, $views);
        }
        if ($paths === $existing) {
            return;
        }
        $finder->setPaths($paths);
        $finder->flush();
    }

    /** Resolves a theme slug's directory and source without scanning all installed themes. */
    private function resolveThemeDir(string $slug): ?array
    {
        $slug = self::ALIASES[$slug] ?? $slug;
        if ($slug === self::DEFAULT) {
            return ['path' => resource_path('themes/'.self::DEFAULT), 'source' => 'bundled'];
        }
        if (! self::validSlug($slug)) {
            return null;
        }
        foreach ($this->roots() as $root => $source) {
            $dir = $root.'/'.$slug;
            if (is_dir($dir)) {
                return ['path' => $dir, 'source' => $source];
            }
        }

        return null;
    }

    private function isThemePath(string $path): bool
    {
        $path = str_replace('\\', '/', $path);
        foreach (array_keys($this->roots()) as $root) {
            if (str_starts_with($path, str_replace('\\', '/', $root).'/')) {
                return true;
            }
        }

        return false;
    }

    private function describe(string $slug, string $dir, string $source): array
    {
        $manifest = self::readManifest($dir);
        $screenshot = $manifest['screenshot'] ?? null;
        $screenshot = is_string($screenshot) && ! str_contains($screenshot, '..') && is_file("$dir/$screenshot") ? $screenshot : null;
        $views = is_dir("$dir/views")
            ? collect(\Illuminate\Support\Facades\File::allFiles("$dir/views"))->filter(fn ($f) => str_ends_with($f->getFilename(), '.blade.php'))->count()
            : 0;

        return [
            'slug' => $slug,
            'name' => (string) ($manifest['name'] ?? $manifest['label'] ?? ucfirst(str_replace('-', ' ', $slug))),
            'version' => (string) ($manifest['version'] ?? '1.0.0'),
            'author' => (string) ($manifest['author'] ?? 'Unknown'),
            'description' => (string) ($manifest['description'] ?? ''),
            'layouts' => array_values(array_filter((array) ($manifest['layouts'] ?? []), 'is_string')),
            'source' => $source,
            'path' => $dir,
            'screenshot' => $screenshot,
            'overrides' => $views,
            'manifest' => $manifest,
        ];
    }

    public static function readManifest(string $dir): array
    {
        $file = "$dir/theme.json";
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? $data : [];
    }
}
