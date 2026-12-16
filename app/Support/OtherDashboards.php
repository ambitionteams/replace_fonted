<?php

namespace App\Support;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;

/**
 * Other admin dashboards of the owner (e.g. the SaluteHost Laravel admin), listed in the admin top bar "Switch" menu
 * and opened in a new tab: staff sign in there with their own login (nothing is passed or stored).
 * Edited at /{admin}/settings#other-dashboards (site_settings.other_dashboards, JSON list of name + url).
 */
final class OtherDashboards
{
    public const DEFAULT = [['name' => 'SaluteHost', 'url' => 'https://salutehost.com/admin']];

    public const MAX = 20;

    /** @return list<array{name: string, url: string}> */
    public static function all(): array
    {
        $saved = app(BrandService::class)->saved()['other_dashboards'] ?? null;
        if ($saved === null) {
            return self::DEFAULT;
        }
        $list = json_decode((string) $saved, true);

        return is_array($list) ? array_values(array_filter($list, fn ($d) => is_array($d) && filled($d['name'] ?? null) && filled($d['url'] ?? null))) : [];
    }

    /** @param list<array{name: string, url: string}> $list */
    public static function save(array $list): void
    {
        SiteSetting::updateOrCreate(['key' => 'other_dashboards'], ['value' => json_encode(array_values($list), JSON_UNESCAPED_SLASHES)]);
    }
}
