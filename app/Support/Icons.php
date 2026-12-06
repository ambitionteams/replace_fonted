<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Lucide icons (ISC licence), vendored as SVG child markup in resources/icons/lucide.php.
 * Regenerate after using a new icon name: `npm run icons` (scans Blade views and config).
 */
class Icons
{
    private static ?array $icons = null;

    public static function paths(string $name): string
    {
        self::$icons ??= require resource_path('icons/lucide.php');

        if (! isset(self::$icons[$name])) {
            if (! app()->isProduction()) {
                throw new RuntimeException("Unknown icon [{$name}]. Run `npm run icons` to vendor it.");
            }
            Log::warning("Unknown icon [{$name}]");

            return '';
        }

        return self::$icons[$name];
    }

    public static function has(string $name): bool
    {
        self::$icons ??= require resource_path('icons/lucide.php');

        return isset(self::$icons[$name]);
    }
}
