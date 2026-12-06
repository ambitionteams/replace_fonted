<?php

namespace App\Services\Brand;

use Illuminate\Support\Facades\View;

/**
 * Frontend themes. The default theme ("daylight", the approved light UI) is resources/views. Another theme lives in
 * resources/themes/{name}/views and only has to contain the views it changes: its folder is put in front of the
 * view finder, so controllers, components and billing code keep returning the same view names.
 * Optional resources/themes/{name}/theme.json: {"label": "...", "assets": ["resources/themes/{name}/app.css", ...]}
 * (add those files to vite.config.js input). The active theme is the "theme" site setting.
 */
class ThemeManager
{
    public const DEFAULT = 'daylight';

    /** @return array<string, string> name => label */
    public function available(): array
    {
        $themes = [self::DEFAULT => 'Daylight & Cobalt (default, light)'];
        foreach (glob(resource_path('themes/*'), GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            $themes[$name] = $this->manifest($name)['label'] ?? ucfirst($name);
        }

        return $themes;
    }

    public function active(): string
    {
        $theme = (string) config('ambition.theme', self::DEFAULT);

        return array_key_exists($theme, $this->available()) ? $theme : self::DEFAULT;
    }

    /** Puts the active theme's views in front of the defaults. */
    public function boot(): void
    {
        $theme = $this->active();
        if ($theme !== self::DEFAULT && is_dir($path = resource_path("themes/{$theme}/views"))) {
            View::getFinder()->prependLocation($path);
        }
    }

    /** Vite entry points for the layout. */
    public function assets(): array
    {
        return $this->manifest($this->active())['assets'] ?? ['resources/css/app.css', 'resources/js/app.js'];
    }

    private function manifest(string $name): array
    {
        $file = resource_path("themes/{$name}/theme.json");

        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }
}
