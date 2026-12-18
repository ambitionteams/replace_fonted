<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Partner setup links for a plan card (config ambition.setup_links.{group}), e.g. AI Agent VPS → DeveloperJet,
 * built like the live ambitionhost.in/agent-hosting page. Returns null for groups without partner links.
 * links: list of [label, url, isFallback]. When the group has `get_on_partner`, the card's "Get {plan}"
 * button opens the first link (same plan size on the partner) instead of our cart (owner, 2026-12-18).
 */
class SetupLinks
{
    /** @return array{config: array, links: list<array{0: string, 1: string, 2: bool}>}|null */
    public static function for(array $plan): ?array
    {
        $cfg = config('ambition.setup_links.'.($plan['group'] ?? ''));
        if (! $cfg) {
            return null;
        }

        $size = Str::after($plan['slug'], $cfg['prefix'] ?? '');
        $links = [];
        foreach ($cfg['apps'] as $app => $options) {
            foreach ($options as $option) {
                [$path, $sizes] = $option;
                if (! in_array($size, $sizes, true)) {
                    continue;
                }
                $target = $option[2][$size] ?? $path.'-'.$size;
                $content = Str::slug($app).'-'.$size;
                $links[] = [$app, "{$cfg['base']}/{$path}?{$cfg['utm']}&utm_content={$content}&plan={$target}#plan-{$target}", false];
                break;
            }
        }
        if (! $links && ! empty($cfg['fallback'])) {
            $links[] = [$cfg['fallback'][0], $cfg['base'].$cfg['fallback'][1].'?'.$cfg['utm'].'&utm_content='.$size, true];
        }

        return $links ? ['config' => $cfg, 'links' => $links] : null;
    }

    /** The partner URL the "Get {plan}" button opens, or null when the plan is bought in our own cart. */
    public static function getUrl(array $plan): ?string
    {
        $set = self::for($plan);

        return $set && ! empty($set['config']['get_on_partner']) ? $set['links'][0][1] : null;
    }
}
