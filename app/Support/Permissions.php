<?php

namespace App\Support;

use Illuminate\Support\Str;

/** The staff permission catalogue (config/permissions.php): names, groups and the admin route => permission map. */
class Permissions
{
    /** @return array<string, array<string, string>> group => [permission => label] */
    public static function groups(): array
    {
        return config('permissions.groups', []);
    }

    /** @return list<string> every permission name */
    public static function all(): array
    {
        return array_keys(array_merge(...array_values(self::groups()) ?: [[]]));
    }

    public static function exists(string $permission): bool
    {
        return in_array($permission, self::all(), true);
    }

    public static function label(string $permission): string
    {
        foreach (self::groups() as $items) {
            if (isset($items[$permission])) {
                return $items[$permission];
            }
        }

        return $permission;
    }

    /** Keeps known permissions only, expands '*', no duplicates. @return list<string> */
    public static function clean(array $permissions): array
    {
        if (in_array('*', $permissions, true)) {
            return self::all();
        }

        return array_values(array_intersect(self::all(), $permissions));
    }

    /**
     * Permissions an admin route needs (any of). null = the route is not in the map (use the route's own middleware
     * roles); [] = any staff member.
     *
     * @return list<string>|null
     */
    public static function forRoute(?string $name): ?array
    {
        if ($name === null || $name === '') {
            return null;
        }
        foreach (config('permissions.routes', []) as $pattern => $needs) {
            if ($pattern === $name || Str::is($pattern, $name)) {
                return (array) $needs;
            }
        }

        return null;
    }
}
